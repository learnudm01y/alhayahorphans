using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Repositories;
using Alhayah.SyncService.Conflicts;
using Alhayah.SyncService.Services;
using Alhayah.SyncService.Storage;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Storage;
using Microsoft.Extensions.Logging;

namespace Alhayah.SyncService.Outbox;

public sealed record OutboxDelivery(Guid OperationId, string SourceId, SyncEnvelope Envelope);

public interface IOutboxTransport
{
    string SourceId { get; }

    Task SendAsync(OutboxDelivery delivery, CancellationToken cancellationToken);
}

public interface IConfirmableOutboxTransport : IOutboxTransport
{
    Task<bool> TrySendAsync(OutboxDelivery delivery, CancellationToken cancellationToken);
}

public sealed record OutboxPassResult
{
    public int SentCount { get; init; }

    public int PendingCount { get; init; }

    public int DeferredCount { get; init; }

    public DateTimeOffset? NextRetryAtUtc { get; init; }
}

public sealed class OutboxProcessor
{
    private readonly ISyncServiceStore _store;
    private readonly IOutboxTransport _transport;
    private readonly string _sourceId;
    private readonly RetryPolicy _retryPolicy;
    private readonly TimeProvider _timeProvider;
    private readonly ILogger<OutboxProcessor> _logger;
    private readonly SemaphoreSlim _passGate = new(1, 1);

    public OutboxProcessor(
        ISyncServiceStore store,
        IOutboxTransport transport,
        RetryPolicy retryPolicy,
        TimeProvider timeProvider,
        ILogger<OutboxProcessor> logger)
    {
        _store = store ?? throw new ArgumentNullException(nameof(store));
        _transport = transport ?? throw new ArgumentNullException(nameof(transport));
        _sourceId = new SyncSourceId(transport.SourceId).Value;
        _retryPolicy = retryPolicy ?? throw new ArgumentNullException(nameof(retryPolicy));
        _timeProvider = timeProvider ?? throw new ArgumentNullException(nameof(timeProvider));
        _logger = logger ?? throw new ArgumentNullException(nameof(logger));
    }

    public async Task<OutboxPassResult> ProcessPendingAsync(CancellationToken cancellationToken = default)
    {
        await _passGate.WaitAsync(cancellationToken).ConfigureAwait(false);
        try
        {
            IReadOnlyList<OutboxOperation> operations;
            await using (LocalStoreDbContext context = _store.CreateContext())
            {
                OutboxCommitSequence sequence = await SyncCommitSequence
                    .LoadPendingAsync(context, _sourceId, cancellationToken)
                    .ConfigureAwait(false);
                operations = SyncCommitSequence.SelectSendable(sequence);
            }

            int sentCount = 0;
            for (int index = 0; index < operations.Count; index++)
            {
                OutboxOperation operation = operations[index];
                DateTimeOffset now = _timeProvider.GetUtcNow();
                if (TryGetNextRetry(operation, out DateTimeOffset nextRetry) && now < nextRetry)
                {
                    return new OutboxPassResult
                    {
                        SentCount = sentCount,
                        DeferredCount = operations.Count - index,
                        NextRetryAtUtc = nextRetry
                    };
                }

                int attemptCount = operation.AttemptCount + 1;
                SyncEnvelope? envelope = ReadDispatchEnvelope(operation);
                if (envelope is null)
                {
                    // No transport retry can repair a committed body that cannot be read or that contradicts
                    // its own row. The row is parked outside the dispatch set on its own, so the rest of the
                    // source round keeps draining and only this chain stays blocked until a review resolves it.
                    await ParkUnreadableAsync(operation.OperationId, cancellationToken).ConfigureAwait(false);
                    continue;
                }

                bool deliveryStarted = false;
                try
                {
                    cancellationToken.ThrowIfCancellationRequested();
                    deliveryStarted = true;
                    OutboxDelivery delivery = new(operation.OperationId, operation.SourceId, envelope);
                    bool confirmed = true;
                    if (_transport is IConfirmableOutboxTransport confirmable)
                    {
                        confirmed = await confirmable.TrySendAsync(delivery, cancellationToken).ConfigureAwait(false);
                    }
                    else
                    {
                        await _transport.SendAsync(delivery, cancellationToken).ConfigureAwait(false);
                    }

                    if (!confirmed)
                    {
                        bool remainsPending = await RecordFailureAsync(
                            operation.OperationId, attemptCount, now, cancellationToken).ConfigureAwait(false);
                        int remainingCount = operations.Count - index;
                        return new OutboxPassResult
                        {
                            SentCount = sentCount,
                            PendingCount = remainsPending ? remainingCount : 0,
                            DeferredCount = remainsPending ? 0 : remainingCount,
                            NextRetryAtUtc = remainsPending ? now + _retryPolicy.GetDelay(attemptCount) : null
                        };
                    }

                    if (await AcknowledgeAsync(operation.OperationId, attemptCount, cancellationToken).ConfigureAwait(false))
                    {
                        sentCount++;
                    }
                }
                catch (OperationCanceledException) when (cancellationToken.IsCancellationRequested)
                {
                    if (deliveryStarted)
                    {
                        await RecordFailureAsync(
                            operation.OperationId,
                            attemptCount,
                            _timeProvider.GetUtcNow(),
                            CancellationToken.None).ConfigureAwait(false);
                    }

                    throw;
                }
                catch (ConflictResolutionRejectedException exception)
                {
                    await using LocalStoreDbContext context = _store.CreateContext();
                    await new ConflictQueue(_timeProvider).RejectAsync(
                        context, operation.OperationId, CancellationToken.None).ConfigureAwait(false);
                    continue;
                }
                catch (Exception exception) when (IsRetryableOrPersistenceFailure(exception))
                {
                    DateTimeOffset failedAtUtc = _timeProvider.GetUtcNow();
                    bool remainsPending = await RecordFailureAsync(
                        operation.OperationId,
                        attemptCount,
                        failedAtUtc,
                        CancellationToken.None).ConfigureAwait(false);
                    if (!remainsPending)
                    {
                        continue;
                    }

                    DateTimeOffset retryAtUtc = failedAtUtc + _retryPolicy.GetDelay(attemptCount);
                    _logger.LogWarning(new EventId(28101), "An outbox operation remains pending after a temporary failure.");
                    return new OutboxPassResult
                    {
                        SentCount = sentCount,
                        PendingCount = 1,
                        NextRetryAtUtc = retryAtUtc
                    };
                }
            }

            return new OutboxPassResult { SentCount = sentCount };
        }
        finally
        {
            _passGate.Release();
        }
    }

    /// <summary>
    /// Reads the committed envelope of a pending row. A body that cannot be parsed, is empty, or names another
    /// operation or source than its own row is unreadable, because dispatching it would guess at the request.
    /// </summary>
    private static SyncEnvelope? ReadDispatchEnvelope(OutboxOperation operation)
    {
        SyncEnvelope? envelope;
        try
        {
            envelope = JsonSerializer.Deserialize<SyncEnvelope>(operation.EnvelopeJson);
        }
        catch (JsonException)
        {
            return null;
        }

        if (envelope is null || envelope.OperationId != operation.OperationId ||
            !string.Equals(envelope.SourceId.Value, operation.SourceId, StringComparison.Ordinal))
        {
            return null;
        }

        return envelope;
    }

    private async Task ParkUnreadableAsync(Guid operationId, CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        OutboxOperation? operation = await context.OutboxOperations.SingleOrDefaultAsync(
            item => item.OperationId == operationId && item.SourceId == _sourceId && item.Status == "Pending",
            cancellationToken).ConfigureAwait(false);
        if (operation is null)
        {
            return;
        }

        operation.Status = SyncCommitSequence.HeldStatus;
        operation.AttemptCount++;
        operation.LastAttemptAtUtc = _timeProvider.GetUtcNow();
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
        _logger.LogWarning(
            new EventId(28112),
            "An outbox row was held for review because its committed body could not be read; no content was logged.");
    }

    private bool TryGetNextRetry(OutboxOperation operation, out DateTimeOffset nextRetry)
    {
        if (operation.AttemptCount > 0 && operation.LastAttemptAtUtc.HasValue)
        {
            nextRetry = operation.LastAttemptAtUtc.Value + _retryPolicy.GetDelay(operation.AttemptCount);
            return true;
        }

        nextRetry = default;
        return false;
    }

    private async Task<bool> AcknowledgeAsync(
        Guid operationId,
        int attemptCount,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        await using IDbContextTransaction transaction = await context.Database
            .BeginTransactionAsync(cancellationToken)
            .ConfigureAwait(false);
        OutboxOperation? operation = await context.OutboxOperations
            .SingleOrDefaultAsync(item => item.OperationId == operationId, cancellationToken)
            .ConfigureAwait(false);
        if (operation is null || operation.Status != "Pending")
        {
            return false;
        }

        operation.Status = "Sent";
        operation.AttemptCount = attemptCount;
        operation.LastAttemptAtUtc = _timeProvider.GetUtcNow();
        await new ConflictQueue(_timeProvider).ConfirmAsync(
            context, operationId, operation.LastAttemptAtUtc.Value, cancellationToken).ConfigureAwait(false);
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
        await transaction.CommitAsync(cancellationToken).ConfigureAwait(false);
        return true;
    }

    private async Task<bool> RecordFailureAsync(
        Guid operationId,
        int attemptCount,
        DateTimeOffset attemptedAtUtc,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        OutboxOperation? operation = await context.OutboxOperations
            .SingleOrDefaultAsync(item => item.OperationId == operationId, cancellationToken)
            .ConfigureAwait(false);
        if (operation is null || operation.Status != "Pending")
        {
            return false;
        }

        operation.Status = "Pending";
        operation.AttemptCount = Math.Max(operation.AttemptCount, attemptCount);
        operation.LastAttemptAtUtc = attemptedAtUtc;
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
        return true;
    }

    private static bool IsRetryableOrPersistenceFailure(Exception exception) =>
        exception is IOException or
            TimeoutException or
            OperationCanceledException or
            JsonException or
            DbUpdateException or
            InvalidOperationException;
}
