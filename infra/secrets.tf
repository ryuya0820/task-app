# 入れ物だけを作る。値を Terraform に書くと tfstate に残るので、AWS CLI で入れる（docs/aws.md を参照）。
# DBのパスワードの入れ物は、RDSが自動で作る（rds.tf）
resource "aws_secretsmanager_secret" "app_key" {
  name        = "task-app/app-key"
  description = "Laravel APP_KEY"

  # 初期設定では削除後も30日間名前が残り、作り直せない。すぐに消えるようにする
  recovery_window_in_days = 0
}
