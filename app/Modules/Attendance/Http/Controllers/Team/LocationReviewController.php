<?php

namespace App\Modules\Attendance\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\ShiftReview;
use App\Modules\Attendance\Services\ShiftReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Sudah ditinjau" on a shift marked for where it was worked (D31, W9 and W10). */
class LocationReviewController extends Controller
{
    public function __invoke(Request $request, ShiftReview $review, ShiftReviews $reviews): RedirectResponse
    {
        $data = $request->validate(
            ['note' => ['nullable', 'string', 'max:500']],
            ['note.max' => __('attendance::messages.review_note_max')],
        );

        $reviews->check($request->user(), $review, $data['note'] ?? null);

        return back()->with('status', __('attendance::messages.review_checked', ['name' => $review->shift->user?->displayName() ?? '']));
    }
}
