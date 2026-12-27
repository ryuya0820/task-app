# ECSタスク用
resource "aws_security_group" "ecs" {
  name        = "task-app-ecs"
  description = "ECS tasks"
  vpc_id      = aws_vpc.main.id
}

# HTTPSがなくパスワードが暗号化されずに送られるので、決めた接続元だけに開く
resource "aws_vpc_security_group_ingress_rule" "ecs_http" {
  for_each = toset(var.allowed_cidrs)

  security_group_id = aws_security_group.ecs.id
  ip_protocol       = "tcp"
  from_port         = 80
  to_port           = 80
  cidr_ipv4         = each.value
}

# ECR・Secrets Manager・RDS につなぐため、外に出る通信は許可する
resource "aws_vpc_security_group_egress_rule" "ecs_all" {
  security_group_id = aws_security_group.ecs.id
  ip_protocol       = "-1"
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_security_group" "rds" {
  name        = "task-app-rds"
  description = "RDS"
  vpc_id      = aws_vpc.main.id
}

# IPアドレスではなく「ECSタスク用のグループが付いているもの」だけを許可する
resource "aws_vpc_security_group_ingress_rule" "rds_from_ecs" {
  security_group_id            = aws_security_group.rds.id
  ip_protocol                  = "tcp"
  from_port                    = 3306
  to_port                      = 3306
  referenced_security_group_id = aws_security_group.ecs.id
}
