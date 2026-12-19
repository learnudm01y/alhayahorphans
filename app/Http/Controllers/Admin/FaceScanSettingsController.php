<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttachmentFaceScan;
use App\Models\FaceMatchSetting;
use App\Support\FaceMatchingSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class FaceScanSettingsController extends Controller
{
    public function index()
    {
        $settings = FaceMatchingSettings::current();
        $rows = [];
        foreach (FaceMatchingSettings::FIELDS as $key => $field) {
            $rows[$key] = $field + [
                'value' => $settings->value($key),
                'source' => FaceMatchingSettings::source($key),
                'env' => config($field['config']),
            ];
        }

        $scanTables = Schema::hasTable('attachment_face_scans');

        return view('admin.system-tools.face-scan-settings', [
            'rows' => $rows,
            'trashAvailable' => Schema::hasTable('attachment_trash'),
            'latestScan' => $scanTables ? AttachmentFaceScan::query()->latest('id')->first() : null,
            'pausedScans' => $scanTables
                ? AttachmentFaceScan::query()->whereIn('status', ['paused', 'failed'])->orderBy('id')->get(['id', 'status', 'auto_threshold'])
                : collect(),
        ]);
    }

    public function update(Request $request)
    {
        $rules = ['reset_keys' => ['sometimes', 'array'], 'reset_keys.*' => ['string', 'in:' . implode(',', array_keys(FaceMatchingSettings::FIELDS))]];
        $labels = [];
        foreach (FaceMatchingSettings::FIELDS as $key => $field) {
            $rules[$key] = $field['type'] === 'bool'
                ? ['sometimes', 'in:0,1']
                : ['sometimes', $field['type'] === 'int' ? 'integer' : 'numeric', 'between:' . $field['min'] . ',' . $field['max']];
            $labels[$key] = $field['label'];
        }
        $validated = $request->validate($rules, [], $labels);

        $reset = $validated['reset_keys'] ?? [];
        $values = array_diff_key(array_intersect_key($validated, FaceMatchingSettings::FIELDS), array_flip($reset));

        $auto = array_key_exists('auto_threshold', $values) ? (float) $values['auto_threshold'] : FaceMatchingSettings::autoThreshold();
        $review = array_key_exists('review_threshold', $values) ? (float) $values['review_threshold'] : FaceMatchingSettings::reviewThreshold();
        if ((array_key_exists('auto_threshold', $values) || array_key_exists('review_threshold', $values)) && $review < $auto + 0.01) {
            throw ValidationException::withMessages([
                'review_threshold' => 'عتبة المراجعة يجب أن تزيد على عتبة المطابقة المؤكدة بـ 0.01 على الأقل.',
            ]);
        }

        DB::transaction(function () use ($values, $reset): void {
            foreach ($values as $key => $value) {
                FaceMatchSetting::set($key, trim((string) $value));
            }
            foreach ($reset as $key) {
                FaceMatchSetting::forget($key);
            }
        });

        return redirect()->route('admin.face-scan-settings.index')->with('success', 'حُفظت إعدادات فحص الوجوه.');
    }
}
