resource "aws_db_subnet_group" "main" {
  name       = "task-app"
  subnet_ids = [for subnet in aws_subnet.private : subnet.id]
}

resource "aws_db_instance" "main" {
  identifier     = "task-app"
  engine         = "mysql"
  engine_version = "8.4"
  instance_class = "db.t4g.micro"
  multi_az       = false

  storage_type      = "gp3"
  allocated_storage = 20
  storage_encrypted = true

  db_name  = "task_app"
  username = "app"

  # パスワードはRDSが作り、Secrets Manager に保存する。Terraform は値を知らないので、tfstate にも残らない
  manage_master_user_password = true

  db_subnet_group_name   = aws_db_subnet_group.main.name
  vpc_security_group_ids = [aws_security_group.rds.id]
  publicly_accessible    = false

  backup_retention_period = 1

  # 学習用に、作り直しやすさを優先する。terraform destroy をすると、データもバックアップも残らない
  deletion_protection = false
  skip_final_snapshot = true
}
