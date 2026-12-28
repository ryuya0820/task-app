terraform {
  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.0"
    }
  }

  # 何を作ったかの記録（tfstate）の置き場所。バケットは bootstrap/ で作る
  backend "s3" {
    bucket = "ryuya0820-task-app-tfstate"
    key    = "infra/terraform.tfstate"
    region = "ap-northeast-1"

    # 同時に2つの apply が動かないようにする
    use_lockfile = true
  }
}

provider "aws" {
  region = "ap-northeast-1"

  # 作るものすべてに付く。AWSの画面で、このアプリのものを見分けるため
  default_tags {
    tags = {
      Project = "task-app"
    }
  }
}
