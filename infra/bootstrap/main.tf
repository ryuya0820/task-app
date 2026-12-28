# terraform destroy で土台を消しても残しておくもの。infra/ とは別に管理する
terraform {
  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.0"
    }
  }
}

provider "aws" {
  region = "ap-northeast-1"

  default_tags {
    tags = {
      Project = "task-app"
    }
  }
}
