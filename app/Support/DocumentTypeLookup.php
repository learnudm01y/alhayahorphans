<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * attachments.file_type يحمل أحياناً document_types.id وأحياناً document_types.pref؛
 * المطابقة تكون بالمعرف أولاً ثم pref (نفس منطق AttachmentAuditService).
 */
class DocumentTypeLookup
{
    /** @return array<int, string> قيم file_type المخزنة التي تُحل طبيعتها إلى $nature */
    public static function valuesOfNature(string $nature): array
    {
        return array_map('strval', array_keys(array_filter(
            self::resolve('file_type'),
            fn ($value) => $value === $nature,
        )));
    }

    /** @return array<string, string|null> قيمة file_type المخزنة => وصف نوع المستند */
    public static function descriptions(): array
    {
        return self::resolve('description');
    }

    /** @return array<string, mixed> القيمة المخزنة => قيمة العمود، بالمعرف أولاً ثم pref */
    private static function resolve(string $column): array
    {
        $byId = [];
        $byPref = [];
        foreach (DB::table('document_types')->get(['id', 'pref', $column]) as $type) {
            $byId[(string) $type->id] = $type->{$column};
            $pref = (string) ($type->pref ?? '');
            if ($pref !== '') {
                $byPref[$pref] = $type->{$column};
            }
        }

        return $byId + $byPref;
    }
}
