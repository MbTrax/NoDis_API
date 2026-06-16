<?php

namespace App\Http\Controllers;

use App\Exceptions\LinkPreviewException;
use App\Http\Requests\LinkPreviewRequest;
use App\Services\LinkPreviewService;
use Illuminate\Http\JsonResponse;
use Throwable;

class LinkPreviewController extends Controller
{
    public function __invoke(
        LinkPreviewRequest $request,
        LinkPreviewService $linkPreviewService,
    ): JsonResponse {
        try {
            return response()->json(
                $linkPreviewService->preview($request->validated('url')),
            );
        } catch (LinkPreviewException $exception) {
            return response()->json([
                'message' => 'Preview unavailable',
            ], $exception->status);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Preview unavailable',
            ], 422);
        }
    }
}
