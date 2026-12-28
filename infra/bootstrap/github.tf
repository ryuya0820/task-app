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

# アカウントIDが入るので、GitHub には Secret として登録する
output "plan_role_arn" {
  value = aws_iam_role.plan.arn
}
