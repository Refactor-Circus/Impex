<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Actions;

use RefactorCircus\Impex\Domains\Message\Events\MessageShowingActionEvent;
use RefactorCircus\Impex\Domains\Message\Events\MessageShowingFailedActionEvent;
use RefactorCircus\Impex\Domains\Message\Events\MessageShownActionEvent;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use Throwable;

final class ShowMessageAction
{
    public function execute(MessageModel $message): MessageModel
    {
        MessageShowingActionEvent::dispatch($message);

        try {
            $result = $this->perform($message);
        } catch (Throwable $exception) {
            MessageShowingFailedActionEvent::dispatch($exception, $message);

            throw $exception;
        }

        MessageShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(MessageModel $message): MessageModel
    {
        return $message;
    }
}
