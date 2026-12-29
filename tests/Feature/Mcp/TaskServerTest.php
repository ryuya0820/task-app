<?php

namespace Tests\Feature\Mcp;

use Laravel\Mcp\Facades\Mcp;
use Tests\TestCase;

class TaskServerTest extends TestCase
{
    /**
     * 認証がないので、HTTPからは使えないようにしておく
     */
    public function test_server_is_registered_only_as_a_local_command(): void
    {
        $this->assertSame(['tasks'], array_keys(Mcp::servers()));
        $this->assertNotNull(Mcp::getLocalServer('tasks'));
    }
}
