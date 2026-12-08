<?php

namespace App\Support\PortalDiagnostics;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يجيب «من صاحب هذا الخطأ؟» من سياق اللوغ ثم من القاعدة.
 * مرحلتان (collect ثم load) حتى يبقى استعلام واحد لكل نوع مفتاح،
 * ولا استعلام داخل حلقة على مئات السطور.
 */
final class IdentityResolver
{
    /** مفاتيح هوية خام صالحة، مرتبة بالأوثق. */
    private const IDENTITY_KEYS = ['identity_raw', 'identity', 'guardian_identity', 'person_identity', 'relation_id_number', 'identity_number'];

    private const FILE_KEYS = ['file_id_number_raw', 'file_id_number', 'existing_file_number', 'file_id', 'data_file_number'];

    private const NAME_KEYS = ['name', 'orphan_name', 'sponsored_person_name', 'guardian_name'];

    /** @var array<string, array<int|string, array>> */
    private array $indexes = ['users' => [], 'sponsorships' => [], 'data' => []];

    private array $pending = ['users' => [], 'sponsorships' => [], 'data' => []];

    public function collect(array $entries): void
    {
        foreach ($entries as $entry) {
            $context = $entry['context'] ?? [];
            foreach (self::IDENTITY_KEYS as $key) {
                $value = $this->identity($context[$key] ?? null);
                if ($value !== null) {
                    $this->pending['data'][] = $value;
                }
            }
            foreach (self::FILE_KEYS as $key) {
                if (is_scalar($context[$key] ?? null) && trim((string) $context[$key]) !== '') {
                    $this->pending['data'][] = (string) $context[$key];
                }
            }
            foreach (['userId', 'user_id'] as $key) {
                if (is_numeric($context[$key] ?? null)) {
                    $this->pending['users'][] = (int) $context[$key];
                }
            }
            foreach (['sponsorship_id', 'existing_sponsorship_id', 'session_sponsorship_id'] as $key) {
                if (is_numeric($context[$key] ?? null)) {
                    $this->pending['sponsorships'][] = (int) $context[$key];
                }
            }
        }
    }

    public function load(): void
    {
        $this->fill('users', 'users', ['id', 'name', 'email'], 'id');
        $this->fill('sponsorships', 'sponsorships', ['id', 'identity_number', 'orphan_name'], 'id');
        // هوية الكفالة هي المفتاح الوحيد في سياق كثير من السطور، فلولا هذا السطر
        // لبقي fromData($sponsorship['identity_number']) بلا فهرس يرجع إليه.
        foreach ($this->indexes['sponsorships'] as $sponsorship) {
            if (is_scalar($sponsorship['identity_number'] ?? null)) {
                $this->pending['data'][] = (string) $sponsorship['identity_number'];
            }
        }
        $this->fill('data', 'data', [
            'id', 'file_id_number', 'data_id_number', 'data_first_name', 'data_father_name',
            'data_grand_father_name', 'data_family_name',
        ], 'file_id_number');
        $this->fillDataByIdentity();
    }

    /** @return array{name:?string, identity:?string, file_no:?string, data_id:?int, source:string} */
    public function resolve(array $context): array
    {
        $row = ['name' => null, 'identity' => null, 'file_no' => null, 'data_id' => null, 'source' => 'unknown'];

        foreach (self::NAME_KEYS as $key) {
            $value = trim((string) ($context[$key] ?? ''));
            if ($value !== '' && $this->usable($value)) {
                $row['name'] = $value;
                break;
            }
        }

        foreach (self::IDENTITY_KEYS as $key) {
            $identity = $this->identity($context[$key] ?? null);
            if ($identity !== null) {
                $row['identity'] = $identity;
                $row['source'] = 'log';
                break;
            }
        }

        foreach (self::FILE_KEYS as $key) {
            $file = trim((string) ($context[$key] ?? ''));
            if ($file !== '' && $this->usable($file)) {
                $row['file_no'] = $file;
                $this->fromData($file, $row);
                break;
            }
        }

        // رقم الملف في ⛔/💥 هو ما كتبه المستخدم وقد لا يوجد في `data`، فبلا هذا
        // الربط يبقى عمود الاسم «—» لسطر يحمل هوية صحيحة.
        if ($row['data_id'] === null && $row['identity'] !== null) {
            $this->fromData($row['identity'], $row);
        }

        foreach (['userId', 'user_id'] as $key) {
            $id = $context[$key] ?? null;
            if (is_numeric($id) && isset($this->indexes['users'][(int) $id])) {
                $user = $this->indexes['users'][(int) $id];
                $row['name'] = $row['name'] ?: ($user['name'] ?: null);
                if ($row['identity'] === null && $this->identity($user['email']) !== null) {
                    $row['identity'] = $this->identity($user['email']);
                    $row['source'] = 'user_id';
                }
                break;
            }
        }

        foreach (['sponsorship_id', 'existing_sponsorship_id', 'session_sponsorship_id'] as $key) {
            $id = $context[$key] ?? null;
            if (is_numeric($id) && isset($this->indexes['sponsorships'][(int) $id])) {
                $sponsorship = $this->indexes['sponsorships'][(int) $id];
                $row['name'] = $row['name'] ?: ($sponsorship['orphan_name'] ?: null);
                if ($row['identity'] === null) {
                    $identity = $this->identity($sponsorship['identity_number']);
                    if ($identity !== null) {
                        $row['identity'] = $identity;
                        $row['source'] = 'sponsorship';
                    }
                }
                $this->fromData($sponsorship['identity_number'], $row);
                break;
            }
        }

        return $row;
    }

    /** هوية صالحة للبحث: أرقام 9–10، لا محجوبة، لا فارغة. */
    private function identity($value): ?string
    {
        $text = trim((string) $value);

        return preg_match('/^\d{9,10}$/', $text) === 1 ? $text : null;
    }

    /**
     * مفتاح الفهرسة الموحّد: الإنتاج يخزّن `data.file_id_number` نصًا بست خانات
     * بأصفار بادئة بينما اللوغ قد يحمل الرقم مجرّدًا، و`data.data_id_number` عمود
     * عددي بينما اللوغ يحمل نصًا. بلا هذا التوحيد لا يلتقي الطرفان ويبقى data_id فارغًا.
     */
    private function key($value): string
    {
        $text = trim((string) $value);
        $stripped = ltrim($text, '0');

        return $stripped === '' ? $text : $stripped;
    }

    private function usable(string $value): bool
    {
        return strpos($value, '*') === false && strpos($value, 'محجوب') === false;
    }

    private function fill(string $bucket, string $table, array $columns, string $keyColumn): void
    {
        $keys = array_values(array_unique(array_filter($this->pending[$bucket], static function ($value) {
            return $value !== null && $value !== '';
        })));

        if ($keys === [] || !Schema::hasTable($table)) {
            return;
        }

        $selectable = array_values(array_filter($columns, static function ($column) use ($table) {
            return Schema::hasColumn($table, $column);
        }));

        if ($selectable === [] || !in_array($keyColumn, $selectable, true)) {
            return;
        }

        try {
            foreach (DB::table($table)->whereIn($keyColumn, $this->variants($keys))->get($selectable) as $row) {
                $values = (array) $row;
                $this->indexes[$bucket][$this->key($values[$keyColumn])] = $values;
            }
        } catch (\Throwable $e) {
            // التشخيص لا يفشل الصفحة لأن جدولًا انهار
        }
    }

    /**
     * القيم الخام ومعها مجرّدة الأصفار ومعها مبطّنة إلى ست خانات: الإنتاج يخزّن
     * `data.file_id_number` نصًا بست خانات (قيس: 15116 صفًا بطول 6) بينما اللوغ
     * قد يحمل الرقم مجرّدًا، والمقارنة النصية لا تساوي بينهما.
     */
    private function variants(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $text = (string) $key;
            $canonical = $this->key($text);
            $out[] = $text;
            $out[] = $canonical;
            if (preg_match('/^\d{1,6}$/', $canonical) === 1) {
                $out[] = str_pad($canonical, 6, '0', STR_PAD_LEFT);
            }
        }

        return array_values(array_unique(array_slice($out, 0, 1500)));
    }

    /** ربط هوية اللوغ بأفراد `data` حين لا يكون رقم الملف مذكورًا. */
    private function fillDataByIdentity(): void
    {
        $identities = array_values(array_unique(array_filter($this->pending['data'], function ($value) {
            return $this->identity($value) !== null;
        })));

        if ($identities === [] || !Schema::hasTable('data') || !Schema::hasColumn('data', 'data_id_number')) {
            return;
        }

        try {
            foreach (DB::table('data')->whereIn('data_id_number', $this->variants($identities))->get() as $row) {
                $this->indexes['data'][$this->key($row->data_id_number)] = (array) $row;
            }
        } catch (\Throwable $e) {
            // تجاهل مقصود
        }
    }

    private function fromData($key, array &$row): void
    {
        $key = $this->key($key);
        if (!isset($this->indexes['data'][$key])) {
            return;
        }

        $data = $this->indexes['data'][$key];
        $parts = array_filter([
            $data['data_first_name'] ?? null, $data['data_father_name'] ?? null,
            $data['data_grand_father_name'] ?? null, $data['data_family_name'] ?? null,
        ], static function ($part) {
            return is_string($part) && trim($part) !== '';
        });

        if ($parts !== []) {
            $row['name'] = $row['name'] ?: implode(' ', $parts);
        }
        if ($row['identity'] === null) {
            $identity = $this->identity($data['data_id_number'] ?? null);
            if ($identity !== null) {
                $row['identity'] = $identity;
                $row['source'] = 'file_id';
            }
        }
        $row['file_no'] = $row['file_no'] ?: (string) ($data['file_id_number'] ?? '');
        if (is_numeric($data['id'] ?? null)) {
            $row['data_id'] = (int) $data['id'];
        }
    }
}
