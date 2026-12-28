# サービスとタスク定義は Terraform ではなく、ecspresso で管理する（deploy/）
resource "aws_ecs_cluster" "main" {
  name = "task-app"
}

resource "aws_cloudwatch_log_group" "app" {
  name              = "/ecs/task-app"
  retention_in_day    = 14
}

# タスク実行ロール。ECS がコンテナを起動するときに使う（アプリのコードからは使えない）
resource "aws_iam_role" "ecs_execution" {
  name = "task-app-ecs-execution"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect    = "Allow"
      Action    = "sts:AssumeRole"
      Principal = { Service = "ecs-tasks.amazonaws.com" }
    }]
  })
}

# ECRからイメージを取り出し、CloudWatch にログを書く権限（AWSが用意しているもの）
resource "aws_iam_role_policy_attachment" "ecs_execution" {
  role       = aws_iam_role.ecs_execution.name
  policy_arn = "arn:aws:iam::aws:policy/service-role/AmazonECSTaskExecutionRolePolicy"
}

# 秘密の値は、この2つだけを読める
resource "aws_iam_role_policy" "read_secrets" {
  name = "read-secrets"
  role = aws_iam_role.ecs_execution.id

  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect = "Allow"
      Action = "secretsmanager:GetSecretValue"
      Resource = [
        aws_db_instance.main.master_user_secret[0].secret_arn,
        aws_secretsmanager_secret.app_key.arn,
      ]
    }]
  })
}
