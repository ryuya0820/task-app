locals {
  # nginx と PHP-FPM のイメージを、別々のリポジトリに置く
  repositories = {
    app   = "task-app"
    nginx = "task-app-nginx"
  }
}

resource "aws_ecr_repository" "main" {
  for_each = local.repositories

  name = each.value

  # イメージが残っていても terraform destroy で消せるようにする
  force_delete = true

  image_scanning_configuration {
    scan_on_push = true
  }
}

resource "aws_ecr_lifecycle_policy" "main" {
  for_each = aws_ecr_repository.main

  repository = each.value.name

  policy = jsonencode({
    rules = [{
      rulePriority = 1
      description  = "Keep the latest 10 images"
      selection = {
        tagStatus   = "any"
        countType   = "imageCountMoreThan"
        countNumber = 10
      }
      action = { type = "expire" }
    }]
  })
}
