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

  # 作るものすべてに付く。AWSの画面で、このアプリのものを見分けるため
  default_tags {
    tags = {
      Project = "task-app"
    }
  }
}
