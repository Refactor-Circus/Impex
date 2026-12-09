<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Actions;

use RefactorCircus\Impex\Domains\Message\Data\MessageBody;
use RefactorCircus\Impex\Domains\Message\Events\MessageBodyShowingActionEvent;
use RefactorCircus\Impex\Domains\Message\Events\MessageBodyShownActionEvent;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Services\MessageBodies;

final class ShowMessageBodyAction
{
    public function __construct(private readonly MessageBodies $bodies) {}

    public function execute(MessageModel $message): MessageBody
    {
        MessageBodyShowingActionEvent::dispatch($message);

        $result = $this->perform($message);

        MessageBodyShownActionEvent::dispatch($message, $result);

        return $result;
    }

    private function perform(MessageModel $message): MessageBody
    {
        return $this->bodies->read($message);
    }
}
