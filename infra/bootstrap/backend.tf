# 自分が作るバケットに置く。最初から作るときの手順は docs/aws.md を参照
terraform {
  backend "s3" {
    bucket       = "ryuya0820-task-app-tfstate"
    key          = "bootstrap/terraform.tfstate"
    region       = "ap-northeast-1"
    use_lockfile = true
  }
}
