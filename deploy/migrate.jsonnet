// マイグレーション用のタスク定義。終わると止まる
local common = import 'common.libsonnet';

common.task('task-app-migrate', [
  common.laravel {
    command: ['php', 'artisan', 'migrate', '--force'],
    logConfiguration: common.logs('migrate'),
  },
])
