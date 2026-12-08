using Alhayah.LocalData.Data;

namespace Alhayah.LocalData.Repositories;

/// <summary>
/// Writes outbox rows for a committed unit of work. Reading pending work is deliberately absent: the durable
/// change log joined through <see cref="SyncCommitSequence"/> is the only ordering and causality source, and a
/// second pending read here would be free to disagree with it about sequence, source scope and rows that have no
/// change-log entry.
/// </summary>
public sealed class OutboxRepository(LocalStoreDbContext context)
{
    private readonly LocalStoreDbContext _context = context ?? throw new ArgumentNullException(nameof(context));

    internal void Add(OutboxOperation operation) => _context.OutboxOperations.Add(operation);
}
