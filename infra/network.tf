locals {
  # RDS のサブネットグループには、2つ以上のAZが必要
  subnets = {
    a = { az = "ap-northeast-1a", public_cidr = "10.0.0.0/24", private_cidr = "10.0.10.0/24" }
    c = { az = "ap-northeast-1c", public_cidr = "10.0.1.0/24", private_cidr = "10.0.11.0/24" }
  }
}

resource "aws_vpc" "main" {
  cidr_block = "10.0.0.0/16"

  tags = {
    Name = "task-app-vpc"
  }
}

resource "aws_internet_gateway" "main" {
  vpc_id = aws_vpc.main.id

  tags = {
    Name = "task-app-igw"
  }
}

# パブリックサブネット。ECSタスクを置く。
# NATゲートウェイを使わないので、タスクはパブリックIPを付けてインターネットに出る
resource "aws_subnet" "public" {
  for_each = local.subnets

  vpc_id            = aws_vpc.main.id
  availability_zone = each.value.az
  cidr_block        = each.value.public_cidr

  tags = {
    Name = "task-app-public-${each.key}"
  }
}

resource "aws_route_table" "public" {
  vpc_id = aws_vpc.main.id

  route {
    cidr_block = "0.0.0.0/0"
    gateway_id = aws_internet_gateway.main.id
  }

  tags = {
    Name = "task-app-public"
  }
}

resource "aws_route_table_association" "public" {
  for_each = aws_subnet.public

  subnet_id      = each.value.id
  route_table_id = aws_route_table.public.id
}

# プライベートサブネット。RDSを置く
resource "aws_subnet" "private" {
  for_each = local.subnets

  vpc_id            = aws_vpc.main.id
  availability_zone = each.value.az
  cidr_block        = each.value.private_cidr

  tags = {
    Name = "task-app-private-${each.key}"
  }
}

# 経路がないので、VPCの中としか通信できない。
# 行ごと省くと、AWSの画面で経路を足されても plan に出ないので、空と書いておく
resource "aws_route_table" "private" {
  vpc_id = aws_vpc.main.id
  route  = []

  tags = {
    Name = "task-app-private"
  }
}

resource "aws_route_table_association" "private" {
  for_each = aws_subnet.private

  subnet_id      = each.value.id
  route_table_id = aws_route_table.private.id
}
