<?php

declare(strict_types=1);

use Laravel\Ai\Contracts\Tool as AgentTool;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\CreateMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\CreateMcpInstructionVersionData;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Impex\Domains\Run\Mcp\Tools\ListRunsTool;
use RefactorCircus\Impex\Mcp\ImpexServer;

/*
 * Cortex 4 picks Impex up on its own from Keystone's package registry: Impex
 * calls nothing of Cortex's, and `impex.cortex.*` decides what is offered.
 * Agents see each tool as `impex__{tool}` (Cortex D-014); `impex.cortex.tools`
 * and published description overrides keep the bare names.
 */

it('registers the MCP server with Cortex, with its declared instructions', function (): void {
    $servers = app(McpServerRegistry::class);

    expect($servers->has('impex'))->toBeTrue()
        ->and($servers->get('impex'))->toBe(ImpexServer::class)
        ->and($servers->defaultInstructions('impex'))->toStartWith('Track and control Impex workflows');
});

it('offers every Impex tool to Cortex agents as impex__{tool}, tagged impex', function (): void {
    $tools = app(ToolRegistry::class);

    $names = array_map(fn (string $class): string => 'impex__'.app($class)->name(), ImpexServer::TOOLS);

    expect(ImpexServer::TOOLS)->toHaveCount(37)
        ->and(array_diff($names, $tools->names()))->toBe([])
        ->and($tools->get('impex__list-runs-tool'))->toBeInstanceOf(AgentTool::class);

    foreach ($names as $name) {
        expect($tools->tagsFor($name))->toContain('impex');
    }
});

it('offers agents the history tool Impex adds to ImpexServer\'s context, and not once impex.keen.history.mcp is off', function (): void {
    // Cortex 4 reads the tools ImpexServer::createContext() really serves,
    // so Keen 4's history tool reaches agents wherever Impex opts in.
    expect(app(ToolRegistry::class)->names())->toContain('impex__list-impex-history-tool');

    config()->set('impex.keen.history.mcp', false);
    app()->forgetInstance(ToolRegistry::class);

    expect(app(ToolRegistry::class)->names())->not->toContain('impex__list-impex-history-tool');
});

it('offers only the tools listed in config', function (): void {
    config()->set('impex.cortex.tools', ['list-runs-tool', 'show-run-tool']);
    app()->forgetInstance(ToolRegistry::class);

    $tools = app(ToolRegistry::class);

    expect($tools->has('impex__list-runs-tool'))->toBeTrue()
        ->and($tools->has('impex__show-run-tool'))->toBeTrue()
        ->and($tools->has('impex__run-flow-tool'))->toBeFalse();
});

it('serves the instructions published in Cortex', function (): void {
    app(CreateMcpInstructionVersionAction::class)->execute('impex', new CreateMcpInstructionVersionData(content: 'Only retry failed runs.', publish: true));

    expect((new ImpexServer(new FakeTransporter))->createContext()->instructions)->toBe('Only retry failed runs.');
});

it('serves tool descriptions published in Cortex, to MCP clients and agents alike', function (): void {
    app(CreateToolDescriptionVersionAction::class)->execute('list-runs-tool', new CreateToolDescriptionVersionData(content: 'List the runs of our nightly syncs.', publish: true));

    expect(app(ListRunsTool::class)->description())->toBe('List the runs of our nightly syncs.')
        ->and(app(ToolRegistry::class)->get('impex__list-runs-tool')->description())->toBe('List the runs of our nightly syncs.');
});

it('lets an agent call an Impex tool with its arguments', function (): void {
    // The tool takes its own request class; without the arguments it would
    // fail validation on `run` rather than look the run up.
    $result = (string) app(ToolRegistry::class)->get('impex__show-run-tool')->handle(new Request(['run' => '01JAAAAAAAAAAAAAAAAAAAAAAA']));

    expect($result)->toContain('Not found.');
});

it('stays out of Cortex when turned off', function (): void {
    app(CreateMcpInstructionVersionAction::class)->execute('impex', new CreateMcpInstructionVersionData(content: 'Only retry failed runs.', publish: true));
    app(CreateToolDescriptionVersionAction::class)->execute('list-runs-tool', new CreateToolDescriptionVersionData(content: 'List the runs of our nightly syncs.', publish: true));

    $integration = Cortex::packages()->for('impex');

    expect($integration->active())->toBeTrue();

    config()->set('impex.cortex.enabled', false);
    app()->forgetInstance(ToolRegistry::class);
    app()->forgetInstance(McpServerRegistry::class);

    $tools = app(ToolRegistry::class)->names();
    $names = array_map(fn (string $class): string => 'impex__'.app($class)->name(), ImpexServer::TOOLS);

    expect($integration->active())->toBeFalse()
        ->and($integration->tools())->toBe([])
        ->and($integration->instructions())->toBeNull()
        ->and($integration->description('list-runs-tool'))->toBeNull()
        ->and(array_intersect($names, $tools))->toBe([])
        ->and($tools)->not->toContain('impex__list-impex-history-tool')
        ->and(app(McpServerRegistry::class)->has('impex'))->toBeFalse()
        ->and((new ImpexServer(new FakeTransporter))->createContext()->instructions)->toStartWith('Track and control Impex workflows')
        ->and(app(ListRunsTool::class)->description())->not->toBe('List the runs of our nightly syncs.');
});
