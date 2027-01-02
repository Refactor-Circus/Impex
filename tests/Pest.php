<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Impex\Mcp\ImpexServer;
use RefactorCircus\Impex\Tests\CortexTestCase;
use RefactorCircus\Impex\Tests\PennantTestCase;
use RefactorCircus\Impex\Tests\RenamedTablesTestCase;
use RefactorCircus\Impex\Tests\TestCase;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\Parity;
use Workbench\App\Models\User;

uses(TestCase::class)->in('Feature', 'Unit');
uses(PennantTestCase::class)->in('Pennant');
uses(CortexTestCase::class)->in('Cortex');
uses(RenamedTablesTestCase::class)->in('Modes/RenamedTables');

/**
 * Sign an operator in to the `api` guard the Impex API routes use by
 * default (`auth:api`, Passport), as a host's page does with Passport's
 * cookie.
 */
function signInToApi(): User
{
    $user = User::forceCreate(['name' => 'Operator', 'email' => 'operator-'.uniqid().'@example.test', 'password' => 'x']);

    test()->actingAs($user, 'api');

    return $user;
}

/**
 * Call a catalog tool the way a client must now reach it: through the
 * execute_tools entry point, since every Impex tool sits behind ToolSearch.
 * A structured answer is checked against the tool's output schema.
 *
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function mcpTool(string $tool, array $arguments = []): TestResponse
{
    return McpTools::call(ImpexServer::class, $tool, $arguments);
}

/**
 * Use-case Actions with no MCP tool, and why.
 *
 * @var array<string, string>
 */
const MCP_EXCEPTIONS = [
    // An artifact download would land here when it is added, because a
    // binary stream has no sensible MCP shape.
    'ShowRunStatsAction' => 'A dashboard aggregate for the Atrium v2 integration; agents use list-runs-tool and its filters (D-005).',
    'SearchRunsAction' => 'The Atrium v2 global search source; agents use list-runs-tool and its filters (D-005).',
    'ShowSettingsSummaryAction' => 'A dashboard settings panel for the Atrium v2 integration that only echoes config; agents use list-runs-tool and its filters (D-005).',
];

/**
 * Actions missing from the HTTP API or MCP, by surface.
 *
 * @return array<string, array<int, string>>
 */
function parityGaps(): array
{
    $root = dirname(__DIR__).'/src';

    return Parity::gaps($root.'/Domains/*/Actions/*.php', [
        'http' => $root.'/Domains/*/Http/Requests/*.php',
        'mcp' => $root.'/Domains/*/Mcp/Requests/*.php',
    ], array_map(fn (): array => ['mcp'], MCP_EXCEPTIONS));
}
