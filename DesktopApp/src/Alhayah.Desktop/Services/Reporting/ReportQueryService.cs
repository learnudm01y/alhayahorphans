using System.IO;
using System.Globalization;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;

namespace Alhayah.Desktop.Services.Reporting;

public interface IReportQueryService
{
    Task<ReportResult> RunAsync(ReportKind kind, ReportFilter? filter = null, CancellationToken token = default);
}

/// <summary>
/// Queries report data exclusively through the SyncService Named Pipe IPC channel.
/// Never opens SQLite directly and never issues HTTP requests.
/// </summary>
public sealed class ReportQueryService(
    ISyncServiceClient client,
    ILocalAuthService authentication,
    TimeProvider? timeProvider = null) : IReportQueryService
{
    private readonly ISyncServiceClient _client = client ?? throw new ArgumentNullException(nameof(client));
    private readonly ILocalAuthService _authentication = authentication ?? throw new ArgumentNullException(nameof(authentication));
    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public async Task<ReportResult> RunAsync(
        ReportKind kind,
        ReportFilter? filter = null,
        CancellationToken token = default)
    {
        if (!_authentication.HasPermission(LocalPermissions.Read) || !_authentication.HasPermission(LocalPermissions.Query))
        {
            throw new UnauthorizedAccessException("لا تملك الجلسة صلاحية قراءة التقارير المحلية.");
        }

        LocalSession session = _client.CurrentSession
            ?? throw new UnauthorizedAccessException("تحتاج التقارير جلسة محلية صالحة.");
        if (session.ExpiresAtUtc <= _clock.GetUtcNow())
        {
            throw new UnauthorizedAccessException("انتهت صلاحية الجلسة المحلية.");
        }

        ReportDefinition definition = ReportDefinition.For(kind);
        if (!session.SourceId.StartsWith(definition.SourcePrefix, StringComparison.Ordinal))
        {
            throw new UnauthorizedAccessException($"التقرير «{definition.TitleArabic}» يتطلب جلسة من مصدر {definition.SourcePrefix}.");
        }

        IReadOnlyList<RepositoryEntity> entities = await QueryAllAsync(session, definition.EntityType, token).ConfigureAwait(false);

        ReportFilter effective = filter ?? new ReportFilter();
        string? searchTerm = string.IsNullOrWhiteSpace(effective.SearchText) ? null : effective.SearchText.Trim();
        string? currencyFilter = string.IsNullOrWhiteSpace(effective.CurrencyCode) ? null : effective.CurrencyCode.Trim().ToUpperInvariant();

        List<ReportRow> rows = [];
        Dictionary<string, (decimal Sum, int Count)> totals = new(StringComparer.Ordinal);
        int pendingCount = 0;
        int provisionalCount = 0;
        int conflictCount = 0;
        int skippedAmounts = 0;
        DateTimeOffset? lastSynced = null;

        foreach (RepositoryEntity entity in entities)
        {
            EntityStateResponse? state = await TryReadStateAsync(session.SourceId, definition.EntityType, entity.ClientUuid, token).ConfigureAwait(false);
            string syncState = state?.SyncState ?? SyncStateCodes.Queued;
            if (state?.LastSuccessfulSourcePullAtUtc is DateTimeOffset pulled && (lastSynced is null || pulled > lastSynced))
            {
                lastSynced = pulled;
            }

            bool isConflict = syncState == SyncStateCodes.Conflict;
            bool isPending = syncState is SyncStateCodes.Queued or SyncStateCodes.Held or SyncStateCodes.Deferred ||
                state?.IdentityState == IdentityStateCodes.PendingReference;
            bool isProvisional = isPending || isConflict || string.IsNullOrWhiteSpace(entity.CanonicalId);

            ReportRow row = BuildRow(definition, entity, syncState, isProvisional, isPending);

            if (effective.FromUtc is DateTimeOffset from && row.EventAtUtc is DateTimeOffset ev1 && ev1 < from)
            {
                continue;
            }

            if (effective.ToUtc is DateTimeOffset to && row.EventAtUtc is DateTimeOffset ev2 && ev2 > to)
            {
                continue;
            }

            if (currencyFilter is not null && !string.Equals(row.CurrencyCode, currencyFilter, StringComparison.OrdinalIgnoreCase))
            {
                continue;
            }

            if (effective.IncludePendingOnly && !row.IsPending)
            {
                continue;
            }

            if (searchTerm is not null && !MatchesSearch(row, searchTerm))
            {
                continue;
            }

            rows.Add(row);
            if (isPending) pendingCount++;
            if (isProvisional) provisionalCount++;
            if (isConflict) conflictCount++;

            if (HasMonetaryColumn(definition))
            {
                if (row.Amount is decimal amt && !string.IsNullOrWhiteSpace(row.CurrencyCode))
                {
                    totals.TryGetValue(row.CurrencyCode, out (decimal Sum, int Count) current);
                    totals[row.CurrencyCode] = (current.Sum + amt, current.Count + 1);
                }
                else
                {
                    skippedAmounts++;
                }
            }
        }

        ReportCurrencyTotal[] orderedTotals = totals
            .OrderBy(pair => pair.Key, StringComparer.Ordinal)
            .Select(pair => new ReportCurrencyTotal(pair.Key, pair.Value.Sum, pair.Value.Count))
            .ToArray();

        return new ReportResult(
            definition,
            session.SourceId,
            _clock.GetUtcNow(),
            lastSynced,
            rows,
            orderedTotals,
            pendingCount,
            provisionalCount,
            conflictCount,
            skippedAmounts);
    }

    private async Task<IReadOnlyList<RepositoryEntity>> QueryAllAsync(
        LocalSession session,
        string entityType,
        CancellationToken token)
    {
        List<RepositoryEntity> all = [];
        HashSet<Guid> seen = [];
        int? expectedTotal = null;
        do
        {
            EntityListResponse page = await _client.QueryEntitiesAsync(new QueryEntitiesRequest
            {
                SourceId = session.SourceId,
                EntityType = entityType,
                Skip = all.Count,
                Take = 200
            }, token).ConfigureAwait(false);

            if (page.TotalCount < 0 || (expectedTotal is int expected && expected != page.TotalCount) ||
                (page.Items.Count == 0 && all.Count < page.TotalCount))
            {
                throw new InvalidDataException("تغيرت بيانات التقرير أثناء القراءة المحلية؛ أعد التشغيل.");
            }

            expectedTotal = page.TotalCount;
            foreach (RepositoryEntity entity in page.Items)
            {
                if (entity.DeletedAtUtc is not null)
                {
                    continue;
                }

                if (seen.Add(entity.ClientUuid))
                {
                    all.Add(entity);
                }
            }
        }
        while (all.Count < expectedTotal.GetValueOrDefault());

        return all;
    }

    private async Task<EntityStateResponse?> TryReadStateAsync(
        string sourceId,
        string entityType,
        Guid clientUuid,
        CancellationToken token)
    {
        try
        {
            return await _client.GetEntityStateAsync(new EntityStateRequest
            {
                SourceId = sourceId,
                EntityType = entityType,
                ClientUuid = clientUuid
            }, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            return null;
        }
    }

    private static ReportRow BuildRow(
        ReportDefinition definition,
        RepositoryEntity entity,
        string syncState,
        bool isProvisional,
        bool isPending)
    {
        JsonObject? payload = null;
        try
        {
            payload = JsonNode.Parse(entity.PayloadJson) as JsonObject;
        }
        catch (JsonException)
        {
            payload = null;
        }

        string Read(string name) => AidExpenseRecord.Display(payload?[name]);
        decimal? amount = TryReadDecimal(payload, "amount");
        string? currency = Read("currencyCode");
        if (string.IsNullOrWhiteSpace(currency))
        {
            currency = Read("currency");
        }

        currency = string.IsNullOrWhiteSpace(currency) ? null : currency.Trim().ToUpperInvariant();

        DateTimeOffset? eventAt = TryReadDate(payload, "occurredAtUtc")
            ?? TryReadDate(payload, "incurredAtUtc")
            ?? TryReadDate(payload, "issuedAtUtc")
            ?? TryReadDate(payload, "start_date")
            ?? entity.UpdatedAtUtc;

        Dictionary<string, string> cells = new(StringComparer.Ordinal)
        {
            ["clientUuid"] = entity.ClientUuid.ToString("D"),
            ["canonicalId"] = entity.CanonicalId ?? string.Empty,
            ["syncState"] = FormatSyncLabel(syncState, isProvisional),
            ["updatedAtUtc"] = entity.UpdatedAtUtc.ToUniversalTime().ToString("yyyy-MM-dd HH:mm", CultureInfo.InvariantCulture),
            ["occurredAtUtc"] = eventAt?.ToUniversalTime().ToString("yyyy-MM-dd HH:mm", CultureInfo.InvariantCulture) ?? string.Empty,
            ["amount"] = amount?.ToString("0.00", CultureInfo.InvariantCulture) ?? string.Empty,
            ["currencyCode"] = currency ?? string.Empty
        };

        switch (definition.Kind)
        {
            case ReportKind.Registrations:
                cells["fileIdNumber"] = Read("file_id_number").Length > 0 ? Read("file_id_number") : Read("fileIdNumber");
                cells["fullName"] = string.Join(' ', new[] { Read("first_name"), Read("father_name"), Read("grand_father_name"), Read("family_name") }
                    .Where(part => !string.IsNullOrWhiteSpace(part)));
                if (string.IsNullOrWhiteSpace(cells["fullName"]))
                {
                    cells["fullName"] = Read("fullName");
                }

                cells["phoneNumber"] = Read("phone_number").Length > 0 ? Read("phone_number") : Read("phoneNumber");
                break;
            case ReportKind.Sponsorships:
                cells["sponsorshipType"] = Read("sponsorship_type");
                cells["status"] = Read("status");
                break;
            case ReportKind.AidOperations:
                cells["aidType"] = Read("aidType");
                break;
            case ReportKind.Expenses:
                cells["category"] = Read("category");
                break;
            case ReportKind.Vouchers:
                cells["serialNumber"] = Read("serialNumber");
                cells["beneficiaryName"] = Read("beneficiaryNameSnapshot");
                break;
        }

        return new ReportRow(
            entity.ClientUuid,
            entity.CanonicalId,
            entity.EntityType,
            cells,
            amount,
            currency,
            eventAt,
            syncState,
            isProvisional,
            isPending);
    }

    private static bool MatchesSearch(ReportRow row, string term) =>
        row.Cells.Values.Any(value => value.Contains(term, StringComparison.OrdinalIgnoreCase));

    private static bool HasMonetaryColumn(ReportDefinition definition) =>
        definition.Columns.Any(column => column.Kind == ReportColumnKind.CurrencyAmount);

    private static decimal? TryReadDecimal(JsonObject? payload, string name)
    {
        if (payload is null || !payload.TryGetPropertyValue(name, out JsonNode? node) || node is not JsonValue value)
        {
            return null;
        }

        if (value.TryGetValue<decimal>(out decimal number))
        {
            return number;
        }

        if (value.TryGetValue<string>(out string? text) &&
            decimal.TryParse(text, NumberStyles.Number, CultureInfo.InvariantCulture, out decimal parsed))
        {
            return parsed;
        }

        return null;
    }

    private static DateTimeOffset? TryReadDate(JsonObject? payload, string name)
    {
        string raw = AidExpenseRecord.Display(payload?[name]);
        if (string.IsNullOrWhiteSpace(raw))
        {
            return null;
        }

        return DateTimeOffset.TryParse(raw, CultureInfo.InvariantCulture,
            DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset parsed)
            ? parsed.ToUniversalTime()
            : null;
    }

    private static string FormatSyncLabel(string syncState, bool isProvisional) => syncState switch
    {
        SyncStateCodes.Sent => isProvisional ? "مؤقت (provisional)" : "متزامن",
        SyncStateCodes.Conflict => "تعارض حرج",
        SyncStateCodes.Held => "محتجز (pending)",
        SyncStateCodes.Deferred => "مؤجل (pending)",
        SyncStateCodes.Queued => "قيد الإرسال (pending)",
        _ => "محلي (provisional)"
    };
}
