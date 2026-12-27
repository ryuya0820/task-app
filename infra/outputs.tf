# terraform output で表示できる。秘密の値そのものは出さない
output "ecr_repository_urls" {
  value = { for name, repository in aws_ecr_repository.main : name => repository.repository_url }
}

output "rds_endpoint" {
  value = aws_db_instance.main.endpoint
}

output "db_password_secret_arn" {
  value = aws_db_instance.main.master_user_secret[0].secret_arn
}

output "app_key_secret_arn" {
  value = aws_secretsmanager_secret.app_key.arn
}
