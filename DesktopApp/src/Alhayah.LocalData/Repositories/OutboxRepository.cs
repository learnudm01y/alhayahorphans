using Alhayah.LocalData.Data;
using Microsoft.EntityFrameworkCore;

namespace Alhayah.LocalData.Repositories;

public sealed class OutboxRepository(LocalStoreDbContext context)
{
    private readonly LocalStoreDbContext _context = context ?? throw new ArgumentNullException(nameof(context));

    public async Task<IReadOnlyList<OutboxOperation>> GetPendingAsync(CancellationToken cancellationToken = default)
    {
        OutboxOperation[] operations = await (
            from operation in _context.OutboxOperations
            join change in _context.LocalChangeLog on operation.OperationId equals change.OperationId into matched
            from change in matched.DefaultIfEmpty()
            where operation.Status == "Pending"
            orderby change == null ? 1 : 0, change.ChangeId, operation.CreatedAtUtc, operation.OperationId
            select operation)
            .ToArrayAsync(cancellationToken)
            .ConfigureAwait(false);
        return operations;
    }

    internal void Add(OutboxOperation operation) => _context.OutboxOperations.Add(operation);
}
