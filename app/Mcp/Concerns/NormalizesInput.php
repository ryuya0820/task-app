<?php

namespace App\Mcp\Concerns;

use Illuminate\Support\Str;
use Laravel\Mcp\Request;

/**
 * 画面からの入力では Laravel が前後の空白を取り、空文字を null にする。MCP では行われないので、検証の前にそろえる
 */
trait NormalizesInput
{
    private function normalize(Request $request): void
    {
        $request->setArguments(array_map(function (mixed $value): mixed {
            $value = is_string($value) ? Str::trim($value) : $value;

            return $value === '' ? null : $value;
        }, $request->all()));
    }
}
