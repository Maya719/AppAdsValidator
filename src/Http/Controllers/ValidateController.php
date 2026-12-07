<?php

namespace Maya719\AppAds\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maya719\AppAds\Validation\Validator;

class ValidateController
{
    public function __invoke(Request $request, Validator $validator): JsonResponse
    {
        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:1048576'],
            'force' => ['sometimes', 'boolean'],
        ]);

        return response()->json(
            $validator->validate((string) ($data['content'] ?? ''), (bool) ($data['force'] ?? false))->toArray()
        );
    }
}
