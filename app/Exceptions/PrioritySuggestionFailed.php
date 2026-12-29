<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * AIから優先度の提案を受け取れなかった。くわしい原因はログに残し、画面には決まった文だけを返す
 */
class PrioritySuggestionFailed extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'AIの提案を受け取れませんでした。'], 502);
    }
}
