<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Impex\Domains\Channel\Actions\ListChannelsAction;
use RefactorCircus\Impex\Domains\Channel\Data\ListChannelsData;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Keystone\Mcp\Requests\Request;

final class ListChannelsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', ChannelModel::class);
    }

    protected function rules(): array
    {
        return ListChannelsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        return $this->structuredCollection(app(ListChannelsAction::class)->execute(ListChannelsData::fromValidated($validated), ImpexAbilities::viewer($this->actor(), 'impex.channels.view')));
    }
}
