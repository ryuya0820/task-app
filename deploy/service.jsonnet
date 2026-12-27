local tfstate = std.native('tfstate');

{
  launchType: 'FARGATE',
  desiredCount: 1,
  deploymentConfiguration: {
    // 新しいタスクが動いてから、古いタスクを止める
    minimumHealthyPercent: 100,
    maximumPercent: 200,
    // 新しいタスクが起動に失敗し続けたら、前の版に戻す
    deploymentCircuitBreaker: { enable: true, rollback: true },
  },
  networkConfiguration: {
    awsvpcConfiguration: {
      subnets: [
        tfstate('aws_subnet.public["a"].id'),
        tfstate('aws_subnet.public["c"].id'),
      ],
      securityGroups: [tfstate('aws_security_group.ecs.id')],
      // NATゲートウェイがないので、ECR や Secrets Manager につなぐために必要
      assignPublicIp: 'ENABLED',
    },
  },
}
