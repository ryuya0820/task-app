# GitHub Actions がAWSに入るための設定。アクセスキーは置かず、実行のたびに短時間だけの権限を受け取る（OIDC）
resource "aws_iam_openid_connect_provider" "github" {
  url            = "https://token.actions.githubusercontent.com"
  client_id_list = ["sts.amazonaws.com"]
}

locals {
  # GitHub が名乗る名前。@ の後ろはユーザーとリポジトリのIDで、同じ名前を取り直した他人は使えない。
  # 確認方法: gh api repos/ryuya0820/task-app/actions/oidc/customization/sub
  github_subject = "repo:ryuya0820@58133299/task-app@1511889390"
}

# PRで terraform plan をするための権限。読み取りだけで、作成・変更・削除はできない
resource "aws_iam_role" "plan" {
  name = "task-app-github-plan"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect    = "Allow"
      Action    = "sts:AssumeRoleWithWebIdentity"
      Principal = { Federated = aws_iam_openid_connect_provider.github.arn }
      Condition = {
        StringEquals = {
          "token.actions.githubusercontent.com:aud" = "sts.amazonaws.com"
          "token.actions.githubusercontent.com:sub" = "${local.github_subject}:pull_request"
        }
      }
    }]
  })
}

# infra/ に新しい種類のものを足すと、ここにも読み取りの権限が必要になることがある
resource "aws_iam_role_policy" "plan" {
  name = "terraform-plan"
  role = aws_iam_role.plan.id

  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Effect   = "Allow"
        Action   = "s3:ListBucket"
        Resource = aws_s3_bucket.tfstate.arn
      },
      {
        Effect   = "Allow"
        Action   = "s3:GetObject"
        Resource = "${aws_s3_bucket.tfstate.arn}/infra/terraform.tfstate"
      },
      {
        # 設定だけを読める。Secrets Manager の値、ログの中身、イメージは読めない
        Effect = "Allow"
        Action = [
          "ec2:Describe*",
          "ecr:DescribeRepositories",
          "ecr:GetLifecyclePolicy",
          "ecr:ListTagsForResource",
          "ecs:DescribeClusters",
          "ecs:ListTagsForResource",
          "logs:DescribeLogGroups",
          "logs:ListTagsForResource",
          "rds:DescribeDBInstances",
          "rds:DescribeDBSubnetGroups",
          "rds:ListTagsForResource",
          "secretsmanager:DescribeSecret",
          "secretsmanager:GetResourcePolicy",
        ]
        Resource = "*"
      },
      {
        Effect = "Allow"
        Action = [
          "iam:GetRole",
          "iam:GetRolePolicy",
          "iam:ListAttachedRolePolicies",
          "iam:ListRolePolicies",
        ]
        Resource = "arn:aws:iam::*:role/task-app-*"
      },
    ]
  })
}

# main からデプロイするための権限。土台（VPCやRDSなど）は変えられない
resource "aws_iam_role" "deploy" {
  name = "task-app-github-deploy"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect    = "Allow"
      Action    = "sts:AssumeRoleWithWebIdentity"
      Principal = { Federated = aws_iam_openid_connect_provider.github.arn }
      Condition = {
        StringEquals = {
          "token.actions.githubusercontent.com:aud" = "sts.amazonaws.com"
          # PRの実行は末尾が pull_request になるので、使えない
          "token.actions.githubusercontent.com:sub" = "${local.github_subject}:ref:refs/heads/main"
        }
      }
    }]
  })
}

data "aws_caller_identity" "current" {}

locals {
  account = data.aws_caller_identity.current.account_id
  ecs     = "arn:aws:ecs:ap-northeast-1:${local.account}"
}

resource "aws_iam_role_policy" "deploy" {
  name = "deploy"
  role = aws_iam_role.deploy.id

  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Effect   = "Allow"
        Action   = "s3:ListBucket"
        Resource = aws_s3_bucket.tfstate.arn
      },
      {
        Effect   = "Allow"
        Action   = "s3:GetObject"
        Resource = "${aws_s3_bucket.tfstate.arn}/infra/terraform.tfstate"
      },
      {
        # 対象を絞れない操作
        Effect = "Allow"
        Action = [
          "application-autoscaling:Describe*",
          "ecr:GetAuthorizationToken",
          "ecs:DescribeTaskDefinition",
          "ecs:RegisterTaskDefinition",
        ]
        Resource = "*"
      },
      {
        # イメージのプッシュ
        Effect = "Allow"
        Action = [
          "ecr:BatchCheckLayerAvailability",
          "ecr:BatchGetImage",
          "ecr:CompleteLayerUpload",
          "ecr:InitiateLayerUpload",
          "ecr:PutImage",
          "ecr:UploadLayerPart",
        ]
        Resource = [
          "arn:aws:ecr:ap-northeast-1:${local.account}:repository/task-app",
          "arn:aws:ecr:ap-northeast-1:${local.account}:repository/task-app-nginx",
        ]
      },
      {
        Effect = "Allow"
        Action = [
          "ecs:CreateService",
          "ecs:DescribeClusters",
          "ecs:DescribeServiceDeployments",
          "ecs:DescribeServiceRevisions",
          "ecs:DescribeServices",
          "ecs:DescribeTasks",
          "ecs:ListServiceDeployments",
          "ecs:ListTagsForResource",
          "ecs:UpdateService",
        ]
        Resource = [
          "${local.ecs}:cluster/task-app",
          "${local.ecs}:service/task-app/*",
          "${local.ecs}:service-deployment/task-app/*",
          "${local.ecs}:service-revision/task-app/*",
          "${local.ecs}:task/task-app/*",
        ]
      },
      {
        # マイグレーション
        Effect   = "Allow"
        Action   = "ecs:RunTask"
        Resource = "${local.ecs}:task-definition/task-app-migrate:*"
      },
      {
        # タスクに渡せるのは、起動用の権限だけ
        Effect    = "Allow"
        Action    = "iam:PassRole"
        Resource  = "arn:aws:iam::${local.account}:role/task-app-ecs-execution"
        Condition = { StringEquals = { "iam:PassedToService" = "ecs-tasks.amazonaws.com" } }
      },
      {
        # APP_KEY が登録済みかどうかだけが分かる。値は読めない
        Effect   = "Allow"
        Action   = "secretsmanager:DescribeSecret"
        Resource = "arn:aws:secretsmanager:ap-northeast-1:${local.account}:secret:task-app/app-key-*"
      },
    ]
  })
}

# アカウントIDが入るので、GitHub には Secret として登録する
output "plan_role_arn" {
  value = aws_iam_role.plan.arn
}

output "deploy_role_arn" {
  value = aws_iam_role.deploy.arn
}
