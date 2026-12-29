<?php

namespace App\Http\Controllers;

use App\Http\Requests\PrioritySuggestionRequest;
use App\Services\PrioritySuggester;
use Illuminate\Http\JsonResponse;

class PrioritySuggestionController extends Controller
{
    public function __invoke(PrioritySuggestionRequest $request, PrioritySuggester $suggester): JsonResponse
    {
        abort_unless(PrioritySuggester::isAvailable(), 404);

        return response()->json($suggester->suggest(
            $request->validated('title'),
            $request->validated('description'),
            $request->validated('due_date'),
        ));
    }
}
