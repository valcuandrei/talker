<?php

namespace App\Services\Training;

use App\MessageRole;
use App\Models\Message;

class DeleteTrainingMessageService
{
    /**
     * @return array{deleted_message_ids: list<int>}
     */
    public function handle(Message $message): array
    {
        $deletedMessageIds = [];

        if ($message->role === MessageRole::User) {
            $assistantMessage = $message->assistantReply()->first();

            if ($assistantMessage) {
                $deletedMessageIds[] = $assistantMessage->id;
                $assistantMessage->delete();
            }

            $deletedMessageIds[] = $message->id;
            $message->delete();

            return [
                'deleted_message_ids' => $deletedMessageIds,
            ];
        }

        $deletedMessageIds[] = $message->id;
        $message->delete();

        return [
            'deleted_message_ids' => $deletedMessageIds,
        ];
    }
}
