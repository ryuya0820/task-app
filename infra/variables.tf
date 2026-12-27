# 値は terraform.tfvars に書く。リポジトリは公開なので、terraform.tfvars は Git に入れない
variable "allowed_cidrs" {
  description = "アプリを開ける接続元。例: [\"203.0.113.5/32\"]"
  type        = list(string)
  default     = []

  validation {
    condition     = alltrue([for cidr in var.allowed_cidrs : can(cidrnetmask(cidr)) && !endswith(cidr, "/0")])
    error_message = "203.0.113.5/32 のような形で書いてください。HTTPSがないので、全員への公開（/0）はできません。"
  }
}
