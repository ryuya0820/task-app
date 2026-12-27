// app.jsonnet と migrate.jsonnet で共通の部品
local tfstate = std.native('tfstate');
local must_env = std.native('must_env');

{
  image(repository):: tfstate('aws_ecr_repository.main["%s"].repository_url' % repository) + ':' + must_env('IMAGE_TAG'),

  logs(prefix):: {
    logDriver: 'awslogs',
    options: {
      'awslogs-group': tfstate('aws_cloudwatch_log_group.app.name'),
      'awslogs-region': 'ap-northeast-1',
      'awslogs-stream-prefix': prefix,
    },
  },

  // Laravel が動くコンテナ
  laravel:: {
    name: 'app',
    image: $.image('app'),
    essential: true,
    environment: [
      { name: 'APP_NAME', value: 'task-app' },
      { name: 'APP_ENV', value: 'production' },
      { name: 'APP_DEBUG', value: 'false' },
      { name: 'LOG_CHANNEL', value: 'stderr' },
      { name: 'LOG_LEVEL', value: 'info' },
      // エラー1件を1行にまとめ、CloudWatch で行ごとに分かれないようにする
      { name: 'LOG_STDERR_FORMATTER', value: 'Monolog\\Formatter\\JsonFormatter' },
      { name: 'DB_CONNECTION', value: 'mysql' },
      { name: 'DB_HOST', value: tfstate('aws_db_instance.main.address') },
      { name: 'DB_DATABASE', value: tfstate('aws_db_instance.main.db_name') },
      { name: 'DB_USERNAME', value: tfstate('aws_db_instance.main.username') },
    ],
    // ここに書くのは置き場所（ARN）だけ。値は、起動するときに ECS が Secrets Manager から読む
    secrets: [
      { name: 'APP_KEY', valueFrom: tfstate('aws_secretsmanager_secret.app_key.arn') },
      { name: 'DB_PASSWORD', valueFrom: tfstate('aws_db_instance.main.master_user_secret[0].secret_arn') + ':password::' },
    ],
  },

  task(family, containers):: {
    family: family,
    requiresCompatibilities: ['FARGATE'],
    networkMode: 'awsvpc',
    cpu: '256',
    memory: '512',
    runtimePlatform: { cpuArchitecture: 'X86_64', operatingSystemFamily: 'LINUX' },
    executionRoleArn: tfstate('aws_iam_role.ecs_execution.arn'),
    containerDefinitions: containers,
  },
}
