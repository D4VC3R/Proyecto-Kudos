<?php

namespace App\Services\Admin;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Deja constancia de cada decisión de moderación en el canal `moderation`.
 */
class ModerationAuditLogger
{
    public function logProposalReview(Proposal $proposal, User $admin, string $status, ?string $notes = null): void
    {
        Log::channel('moderation')->info('admin.proposal.review', [
            'proposal_id' => $proposal->id,
            'admin_id' => $admin->id,
            'status' => $status,
            'admin_notes' => $notes,
            'reviewed_at' => now()->toIso8601String(),
        ]);
    }

    public function logItemModeration(Item $item, User $admin, string $action, array $changes = [], ?string $reason = null): void
    {
        Log::channel('moderation')->info('admin.item.moderation', [
            'item_id' => $item->id,
            'admin_id' => $admin->id,
            'action' => $action,
            'changes' => $changes,
            'reason' => $reason,
            'moderated_at' => now()->toIso8601String(),
        ]);
    }

    public function logUserBanChange(User $targetUser, User $admin, string $action, array $context = []): void
    {
        Log::channel('moderation')->info('admin.user.ban', [
            'user_id' => $targetUser->id,
            'admin_id' => $admin->id,
            'action' => $action,
            'context' => $context,
            'changed_at' => now()->toIso8601String(),
        ]);
    }

    public function logReportResolution(Report $report, User $admin, string $action, ?string $note = null, array $context = []): void
    {
        Log::channel('moderation')->info('admin.report.resolve', [
            'report_id' => $report->id,
            'reportable_type' => $report->reportableAlias(),
            'reportable_id' => $report->reportable_id,
            'reason' => $report->reason,
            'admin_id' => $admin->id,
            'action' => $action,
            'note' => $note,
            'context' => $context,
            'resolved_at' => now()->toIso8601String(),
        ]);
    }

    public function logCommentModeration(ItemComment $comment, User $admin, string $action, ?string $reason = null): void
    {
        Log::channel('moderation')->info('admin.comment.moderation', [
            'comment_id' => $comment->id,
            'item_id' => $comment->item_id,
            'author_id' => $comment->user_id,
            'admin_id' => $admin->id,
            'action' => $action,
            'reason' => $reason,
            'moderated_at' => now()->toIso8601String(),
        ]);
    }
}
