<?php

namespace App\Http\Controllers;

use App\Services\OwnerApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerApprovalController extends Controller
{
    public function verify(Request $request, OwnerApprovalService $approvals): JsonResponse
    {
        abort_if($request->user()?->isSuperAdmin(), 403, 'Super admin tidak punya akses ke data bisnis.');

        $data = $request->validate([
            'pin' => ['required', 'digits:6'],
        ], [
            'pin.required' => 'PIN owner wajib diisi.',
            'pin.digits' => 'PIN owner harus 6 digit angka.',
        ]);

        $approver = $approvals->verifyPin($data['pin'], $request);

        return response()->json([
            'ok' => true,
            'approver' => [
                'id' => $approver->id,
                'name' => $approver->name,
            ],
        ]);
    }
}
