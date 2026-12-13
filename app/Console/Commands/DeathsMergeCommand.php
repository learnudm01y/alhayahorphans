<?php

namespace App\Console\Commands;

use App\Services\DeathRegistryMergeService;
use Illuminate\Console\Command;

/**
 * DeathsMergeCommand
 *
 * الدمج من سطر الأوامر: نفس منطق الشاشة لكنه بلا مهلة HTTP وبحدٍّ اختياري للصفوف،
 * فيُستخدم للتجربة على عيّنة صغيرة قبل تشغيل الدمج الكامل، و--dry-run تعرض تقسيم
 * الأسماء قبل أي كتابة في السجل المدني.
 */
class DeathsMergeCommand extends Command
{
    protected $signature = 'deaths:merge
                            {--limit= : أقصى عدد صفوف تُعالَج في هذه التشغيل}
                            {--dry-run : حساب وتقرير بلا أي كتابة}
                            {--reset : تصفير المؤشّر وعداد التقدّم قبل التشغيل}';

    protected $description = 'دمج قائمة الوفيات مع السجل المدني: وسم الموجود وإنشاء الغائب';

    public function handle(DeathRegistryMergeService $service): int
    {
        $limit = $this->option('limit') === null ? null : (int) $this->option('limit');
        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('reset')) {
            $service->reset();
            $this->info('تم تصفير المؤشّر وعداد التقدّم.');
        }

        $this->info('سجلات الوفيات بانتظار الدمج: '.$service->pendingCount());

        if ($limit === null && ! $dryRun && ! $this->confirm('سيكتب الأمر في السجل المدني (وسم + إنشاء). متابعة؟')) {
            return Command::SUCCESS;
        }

        $started = microtime(true);
        $stats = $service->run($limit, $dryRun);
        $seconds = round(microtime(true) - $started, 1);

        $this->table(
            ['المعالَجة', 'موسومة', 'مُنشأة', 'خانة ناقصة', 'غير صالحة', 'المؤشّر', 'الحالة', 'الثواني'],
            [[
                $stats['processed'], $stats['flagged'], $stats['created'],
                $stats['placeholder'], $stats['invalid'], $stats['cursor'],
                $stats['phase'].' '.($stats['finished'] ? 'منتهٍ' : 'متبقٍّ'), $seconds,
            ]]
        );

        if ($dryRun || $stats['created'] > 0) {
            $rows = array_map(fn (array $sample) => [
                $sample['identity'], $sample['action'], $sample['name'],
                $sample['first'], $sample['father'], $sample['grand'] ?? '—', $sample['family'],
            ], $stats['samples']);

            if ($rows !== []) {
                $this->table(
                    ['الهوية', 'العمل', 'الاسم الأصلي', 'اسم', 'أب', 'جد', 'عائلة'],
                    $rows
                );
            }
        }

        $this->info('بقي بانتظار الدمج: '.$service->pendingCount());
        $this->info('موسومة (1): '.$service->flaggedCount().' — مُنشأة (2): '.$service->createdCount());

        if (! $dryRun && ! $stats['finished']) {
            $this->warn('لم تكتمل الجولة؛ أعد التشغيل ليستأنف من المؤشّر '.$stats['cursor'].'.');
        }

        return Command::SUCCESS;
    }
}
