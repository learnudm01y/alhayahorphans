<?php

namespace App\Models;

use App\Support\DeceasedIdentityIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * سجل الوفيات — داخل قاعدة بيانات السجل المدني (civilregistry)
 */
class DeathRecord extends Model
{
    /** الحالات الثلاث المعروفة في عمود status (varchar(20)) */
    public const STATUS_DEAD    = 'متوفى';
    public const STATUS_ALIVE   = 'حي';
    public const STATUS_UNKNOWN = 'غير محدد';

    /**
     * تراتيب الحالات: عند تكرار الهوية في ملف أو استيراد لاحق تفوز الرتبة الأعلى،
     * فلا يُخفِّض استيراد جديد حالة «متوفى» مسجّلة سابقاً، وأي حالة مؤكدة تستبدل «غير محدد».
     */
    private const STATUS_RANK = [
        self::STATUS_UNKNOWN => 1,
        self::STATUS_ALIVE   => 2,
        self::STATUS_DEAD    => 3,
    ];

    /** قيم تُقرأ من ملفات السجل المدني وتعني أن الشخص على قيد الحياة */
    private const ALIVE_TOKENS = [
        'حي', 'حياة', 'على قيد الحياة', 'موجود', 'لم يتوفى', 'غير متوفى', 'alive', 'living', 'لا', 'no',
    ];

    /** قيم تعني الوفاة صراحةً */
    private const DEAD_TOKENS = [
        'متوفى', 'توفى', 'متوفية', 'متوفة', 'المتوفى', 'المتوفية', 'الميت', 'ميت', 'وفاة',
        'dead', 'deceased', 'death', 'نعم', 'yes',
    ];

    /** رؤوس الأعمدة المقبولة لعمود الحالة (تُطبَّع قبل المطابقة) */
    public const STATUS_HEADERS = [
        'الحالة', 'الحالة الحيوية', 'الحالة الحياتية', 'حالة الوفاة', 'تاريخ الوفاة',
        'status', 'state', 'CI_DEAD_DT', 'd',
    ];

    protected $connection = 'civilregistry';

    protected $table = 'deaths_list';

    protected $fillable = [
        'identity_number',
        'name',
        'status',
        'civil_matched',
        'source_file',
        'imported_by',
    ];

    /**
     * عدد صحيح لا منطقي: 0 لم يُعالَج، 1 وُسمت مطابقته، 2 أُنشئ له سجل في persons.
     * cast المنطقي كان يحوّل القيمة 2 إلى true فتُقرأ مطابقةً وقد كُتبت في السجل المدني.
     */
    protected $casts = [
        'civil_matched' => 'integer',
    ];

    /**
     * تحويل أي قيمة حالة مقروءة من ملف Excel إلى إحدى الحالات الثلاث.
     *
     * القيمة الفارغة أو غير المفهومة ترجع «غير محدد» ولا ترجع «متوفى»، لأن
     * الافتراض إلى «متوفى» كان يحوّل استيراد ملف سجل مدني كامل إلى وفيات جماعية.
     */
    public static function normalizeStatus($value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return self::STATUS_UNKNOWN;
        }

        // الأرقام تُقرأ قبل التطبيع: normalizeArabicText تعتبر «0» قيمة فارغة (empty)
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $raw)) {
            // ترميز السجل المدني الرقمي: 0 = حي، وأي قيمة أخرى = متوفى
            return (float) str_replace(',', '.', $raw) > 0 ? self::STATUS_DEAD : self::STATUS_ALIVE;
        }

        $clean = mb_strtolower(normalizeArabicText($raw), 'UTF-8');
        if ($clean === '') {
            return self::STATUS_UNKNOWN;
        }

        if (in_array($clean, self::tokenSet(self::ALIVE_TOKENS), true)) {
            return self::STATUS_ALIVE;
        }
        if (in_array($clean, self::tokenSet(self::DEAD_TOKENS), true)) {
            return self::STATUS_DEAD;
        }

        // تاريخ وفاة مكتوب كنص يعني الوفاة صراحةً
        if (preg_match('/^\d{4}[-\/.]\d{1,2}[-\/.]\d{1,2}$/', $clean)
            || preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}$/', $clean)) {
            return self::STATUS_DEAD;
        }

        return self::STATUS_UNKNOWN;
    }

    /**
     * يطبّع قوائم النصوص مرة واحدة، فلا تفلت اختلافات الهمزة والتاء المربوطة
     * بين ما يُكتب في الكود وما يأتي من ملف Excel.
     */
    private static function tokenSet(array $tokens): array
    {
        static $sets = [];

        $key = implode('|', $tokens);
        if (!isset($sets[$key])) {
            $sets[$key] = array_values(array_unique(array_map(
                fn (string $token) => mb_strtolower(normalizeArabicText($token), 'UTF-8'),
                $tokens
            )));
        }

        return $sets[$key];
    }

    public static function rank(?string $status): int
    {
        return self::STATUS_RANK[$status] ?? self::STATUS_RANK[self::STATUS_UNKNOWN];
    }

    /** يقبل أي مدخل مستخدم ويعيد أحد مفاتيح الفلترة المعروفة */
    public static function statusKey($key): string
    {
        $key = is_string($key) ? $key : '';

        return in_array($key, ['all', 'dead', 'alive', 'unknown'], true) ? $key : 'all';
    }

    /**
     * الفلتر الوحيد المعتمد لقائمة الوفيات: 'all' يعرض كل السجلات بما فيها
     * الحالات غير المفهومة، فلا يختفي أي صف من الشاشة.
     */
    public function scopeStatusKey(Builder $query, ?string $key): Builder
    {
        return match (self::statusKey($key)) {
            'dead'    => $query->where('status', self::STATUS_DEAD),
            'alive'   => $query->where('status', self::STATUS_ALIVE),
            'unknown' => $query->where(function (Builder $q) {
                $q->whereNull('status')
                  ->orWhereNotIn('status', [self::STATUS_DEAD, self::STATUS_ALIVE]);
            }),
            default   => $query,
        };
    }

    /**
     * بحث برقم الهوية بمطابقة تامّة على الفهرس: الأرقام العربية والفواصل تُطبَّع،
     * وقيمة بلا أرقام كافية تُرجع صفر صف بدل أن تُظهر القائمة كلها.
     */
    public function scopeIdentityNumber(Builder $query, $value): Builder
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return $query;
        }

        $exact = DeceasedIdentityIndex::normalize($raw) ?: trim(preg_replace('/\D/', '', $raw));

        return $exact === '' ? $query->whereRaw('1 = 0') : $query->where('identity_number', $exact);
    }
}
