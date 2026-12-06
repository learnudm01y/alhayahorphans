<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * يستقبل تشخيصاً مسطّحاً يرسله المتصفح عند فشل خطوة لا يراها الخادم
 * (قصّ، فحص وجه، رفع جزء). الهدف أن يُقرأ سبب الفشل لاحقاً بدل
 * أن يبقى المستخدم وحده يعرف أن الرفع «فشل».
 *
 * المسار داخل مجموعة web (جلسة + CSRF) كمسارات face، ومتاح للزائر.
 */
class ClientLogController extends Controller
{
    public function log(Request $request): JsonResponse
    {
        try {
            $payload = $request->validate([
                'stage' => 'required|string|max:40',
                'message' => 'required|string|max:500',
                'status' => 'nullable|integer|min:100|max:599',
                'file_name' => 'nullable|string|max:255',
                'file_id_number' => 'nullable|string|max:20',
                'file_size' => 'nullable|integer|min:0',
                'chunk_index' => 'nullable|integer|min:0',
                'total_chunks' => 'nullable|integer|min:1',
                'upload_uid' => 'nullable|string|max:64',
            ]);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'error' => 'bad-payload'], 422);
        }

        try {
            Log::channel('client_errors')->warning('client:' . $payload['stage'], [
                'message' => $payload['message'],
                'status' => $payload['status'] ?? null,
                'file_name' => $payload['file_name'] ?? null,
                'file_size' => $payload['file_size'] ?? null,
                'file_id_number' => $payload['file_id_number'] ?? null,
                'chunk' => isset($payload['chunk_index'])
                    ? $payload['chunk_index'] . '/' . ($payload['total_chunks'] ?? '?')
                    : null,
                'upload_uid' => $payload['upload_uid'] ?? null,
                'userId' => optional($request->user())->id,
                'ip' => $request->ip(),
                'ua' => mb_substr((string) $request->userAgent(), 0, 160),
                'page' => mb_substr((string) $request->headers->get('referer'), 0, 200),
            ]);
        } catch (Throwable $e) {
            // لا يجوز أن يتحول التشخيص نفسه إلى عطل يرى المستخدم أثره.
            report($e);
        }

        return response()->json(['ok' => true]);
    }
}
