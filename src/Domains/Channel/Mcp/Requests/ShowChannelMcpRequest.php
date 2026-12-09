<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Impex\Domains\Channel\Actions\ShowChannelAction;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Domains\Channel\Resources\ChannelResource;

final class ShowChannelMcpRequest extends ChannelMcpRequest
{
    protected function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        $stored = ChannelModel::query()->where('name', $this->name())->first();

        return $stored instanceof ChannelModel
            ? $this->allows('view', $stored)
            : $this->allows('viewConfigured', ChannelModel::class);
    }

    protected function rules(): array
    {
        return [
            'channel' => ['required', 'string', 'max:191'],
        ];
    }

    protected function handle(array $validated): ResponseFactory
    {
        $channel = app(ShowChannelAction::class)->execute($this->name());

        return (new ChannelResource($channel))->toStructuredResponse();
    }

    private function name(): string
    {
        /** @var string $name */
        $name = $this->get('channel');

        return $name;
    }
}
