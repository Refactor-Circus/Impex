<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Requests;

use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Keystone\Http\Requests\Request;

abstract class MessageRequest extends Request
{
    protected function message(): MessageModel
    {
        $message = $this->route('message');

        if (! $message instanceof MessageModel) {
            abort(404);
        }

        return $message;
    }
}
