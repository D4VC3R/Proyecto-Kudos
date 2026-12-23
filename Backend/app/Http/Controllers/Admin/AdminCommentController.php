<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ModerateCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HideItemCommentRequest;
use App\Http\Resources\Items\ItemCommentResource;
use App\Models\ItemComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCommentController extends Controller
{
    public function __construct(private readonly ModerateCommentAction $moderateComment) {}

    public function hide(HideItemCommentRequest $request, ItemComment $comment): JsonResponse
    {
        $this->moderateComment->execute($comment, $request->user(), ModerateCommentAction::ACTION_HIDE, $request->validated('reason'));

        return $this->respondMutation(
            'Comentario ocultado correctamente.',
            new ItemCommentResource($comment->fresh(ItemComment::AUTHOR_RELATIONS)),
        );
    }

    public function unhide(Request $request, ItemComment $comment): JsonResponse
    {
        $this->moderateComment->execute($comment, $request->user(), ModerateCommentAction::ACTION_UNHIDE);

        return $this->respondMutation(
            'Comentario restaurado correctamente.',
            new ItemCommentResource($comment->fresh(ItemComment::AUTHOR_RELATIONS)),
        );
    }

    public function destroy(Request $request, ItemComment $comment): JsonResponse
    {
        $this->moderateComment->execute($comment, $request->user(), ModerateCommentAction::ACTION_DELETE);

        return $this->respondMutation('Comentario eliminado correctamente.');
    }
}
