<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * مفاتيح «مرفقات المعيل/الأفراد/المتوفين» في admin/sponsors/fields-management.
     * الافتراضي 1 حتى لا تتغيّر سلوك الجمعيات العاملة قبل أن يقرّر الأدمن الإلغاء.
     */
    private const COLUMNS = [
        'field_guardian_attachments_section' => 'مرفقات المعيل',
        'field_family_attachments_section' => 'مرفقات الأفراد',
        'field_deceased_attachments_section' => 'مرفقات المتوفين',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('sponsor_field_settings')) {
            return;
        }

        foreach (self::COLUMNS as $column => $comment) {
            if (Schema::hasColumn('sponsor_field_settings', $column)) {
                continue;
            }

            Schema::table('sponsor_field_settings', function (Blueprint $table) use ($column, $comment): void {
                // بلا after(): عمدة الترتيب قد يتأخر عن الترحيل في قاعدة الإنتاج
                $table->boolean($column)->default(1)->comment($comment);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('sponsor_field_settings')) {
            return;
        }

        $existing = array_values(array_filter(
            array_keys(self::COLUMNS),
            fn (string $column) => Schema::hasColumn('sponsor_field_settings', $column)
        ));

        if ($existing !== []) {
            Schema::table('sponsor_field_settings', function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
