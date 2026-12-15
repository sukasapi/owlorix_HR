<?php

namespace App\Modules\Schedules\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Schedules\Services\WeekAgenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The week board on Hari ini (docs/21). Loaded by the page after it renders, so clocking in never waits for it. */
class AgendaController extends Controller
{
    public function week(Request $request, WeekAgenda $agenda): JsonResponse
    {
        $scope = $request->validate(['cakupan' => ['nullable', Rule::in(['mine', 'all'])]])['cakupan'] ?? 'mine';

        return response()->json($agenda->build($request->user(), $scope));
    }
}
