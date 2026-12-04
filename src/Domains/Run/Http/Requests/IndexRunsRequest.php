<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Run\Actions\ListRunsAction;
use RefactorCircus\Impex\Domains\Run\Data\ListRunsData;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Resources\RunResource;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Keystone\Http\Requests\Request;

final class IndexRunsRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', RunModel::class);
    }

    public function rules(): array
    {
        return ListRunsData::rules();
    }

    public function persist(): JsonResponse
    {
        $runs = app(ListRunsAction::class)->execute(ListRunsData::fromValidated($this->validated()), ImpexAbilities::viewer($this->actor(), 'impex.runs.view'));

        return RunResource::collection($runs)->response();
    }
}
