<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Mcp\Requests;

use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Keystone\Mcp\Requests\Request;

abstract class MessageMcpRequest extends Request
{
    protected function message(): MessageModel
    {
        /** @var string $id */
        $id = $this->get('message');

        return MessageModel::query()->findOrFail($id);
    }
}
