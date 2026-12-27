# タスク定義とサービスは、アプリを動かすときに追加する
resource "aws_ecs_cluster" "main" {
  name = "task-app"
}
