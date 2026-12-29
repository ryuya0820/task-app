<?php

use App\Mcp\Servers\TaskServer;
use Laravel\Mcp\Facades\Mcp;

// 手元のPCで `php artisan mcp:start tasks` として動かす。認証がないので、HTTPで公開する Mcp::web は使わない
Mcp::local('tasks', TaskServer::class);
