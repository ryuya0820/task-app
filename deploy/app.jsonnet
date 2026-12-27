// アプリのタスク定義。nginx と PHP-FPM を1つのタスクで動かす
local common = import 'common.libsonnet';

common.task('task-app', [
  common.laravel {
    logConfiguration: common.logs('app'),
    healthCheck: {
      command: ['CMD', 'php', '-r', 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);'],
      interval: 10,
      retries: 3,
      startPeriod: 30,
    },
  },
  {
    name: 'nginx',
    image: common.image('nginx'),
    essential: true,
    portMappings: [{ containerPort: 80, protocol: 'tcp' }],
    // PHP-FPM が受け付けられるようになってから起動する
    dependsOn: [{ containerName: 'app', condition: 'HEALTHY' }],
    logConfiguration: common.logs('nginx'),
    healthCheck: {
      command: ['CMD', 'wget', '-q', '-O', '/dev/null', 'http://127.0.0.1/up'],
      interval: 10,
      retries: 3,
      startPeriod: 10,
    },
  },
])
