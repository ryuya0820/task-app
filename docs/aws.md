# AWSの構成とデプロイ

全体のつながりは、[README の構成図](../README.md#構成図)を参照。コマンドは、書いてあるもの以外は `task-app` のフォルダで実行する。

## AWSの構成（Terraform）

`infra/` に、AWSに作るものを Terraform で書いている。Terraform・AWS CLI・ecspresso・`gh` は、コンテナではなく WSL に直接入れて使う（入れ方は [setup.md](setup.md) の「AWSで使う道具を入れる」）。アプリ自体は、この土台の上に ecspresso でデプロイする（次の章）。

| ファイル | 作るもの |
|---|---|
| `network.tf` | VPC、サブネット（2つのAZにパブリックとプライベートを1つずつ）、インターネットゲートウェイ |
| `security_groups.tf` | 通信の許可。アプリは決めた接続元だけが開け、RDS には ECSタスクからの3306番だけがつながる |
| `ecr.tf` | nginx と PHP-FPM のイメージの置き場所。それぞれ新しい10個だけ残る |
| `rds.tf` | MySQL 8.4（`db.t4g.micro`）。パスワードは RDS が作り、Secrets Manager に入る |
| `ecs.tf` | ECSクラスター、ログの置き場所（14日で消える）、起動に使う権限 |
| `secrets.tf` | `APP_KEY` の入れ物。値は手で入れる |
| `bootstrap/` | 消さずに残すもの。`tfstate` の置き場所（S3）と、GitHub Actions がAWSに入るための権限 |

NATゲートウェイは固定料金がかかるので使わない。ECSタスクはパブリックサブネットに置き、パブリックIPでインターネットに出る。

```bash
aws sts get-caller-identity   # どのAWSアカウントで操作するかを確認
cd infra
terraform init                # 最初の1回と、プロバイダーの版を変えたとき
terraform plan                # 何が作られ、変わり、消えるかを確認（AWSは変わらない）
terraform apply               # AWSに反映（内容を確認して yes と打つ）
terraform destroy             # 作ったものをすべて消す（内容を確認して yes と打つ）
```

- 土台だけで1か月に約22ドル、アプリも動かすと約37ドルかかる（2026年12月時点。無料枠と税は含まない）。使わないときは消す。
- `terraform destroy` をすると、RDS のデータも ECR のイメージも残らない。アプリが動いているときは、先に「すべて消す」の手順でアプリを消す。
- `tfstate` は、Terraform が何を作ったかの記録。S3 のバケット `ryuya0820-task-app-tfstate` にあり、手元・GitHub Actions・ecspresso が同じものを読む。前の版も90日残る。
- `infra/` で `terraform destroy` をしても、`bootstrap/` のものは残る。かかるのは S3 のごくわずかな料金だけ。
- `.terraform.lock.hcl` は、プロバイダーの版をそろえるためのファイルなので、Git に入れる。

### PRで `terraform plan` を確認する（GitHub Actions）

`infra/` を変えた PR では、書式と設定を確認し、`terraform plan` の結果（追加・変更・削除の一覧）を PR にコメントする。設定は `.github/workflows/terraform.yml`。

- `bootstrap/` は対象に入らないので、変えたときは手元で `plan` を確認する。
- 使う権限は読み取りだけで、`apply` は手元で行う。`infra/` に新しい種類のものを足して権限エラーになったら、`bootstrap/github.tf` に読み取りの権限を足して `apply` する。
- リポジトリは公開なので、値は出さず、IPアドレスとAWSのアカウントIDは伏せる。

GitHub の Secret を2つ使う。

```bash
# task-app のフォルダで実行する
terraform -chdir=infra/bootstrap output -raw plan_role_arn | gh secret set AWS_PLAN_ROLE_ARN
sed -n 's/^allowed_cidrs *= *//p' infra/terraform.tfvars | gh secret set TF_ALLOWED_CIDRS
```

### 別のAWSアカウントで最初から作る

`bootstrap/` は、自分の `tfstate` も自分が作る S3 に置く。最初の1回だけ、手元に置いて作ってから S3 に移す。

```bash
cd infra/bootstrap
mv backend.tf backend.tf.off
terraform init && terraform apply
mv backend.tf.off backend.tf
terraform init -migrate-state      # S3 に移すか聞かれたら yes と打つ
```

バケット名は世界中で重複できないので、必要なら `state.tf`・`backend.tf`・`infra/main.tf`・`deploy/ecspresso.yml` の名前を変える。

### `APP_KEY` を入れる

`terraform apply` のあとに1回だけ行う。`destroy` で消すと、次に作ったときにもう一度必要になる。開発環境とは別の値を作り、画面に出さずにそのまま入れる。

```bash
# task-app のフォルダで実行する
(umask 077; docker compose exec -T app php artisan key:generate --show --no-ansi | tr -d '\r\n' > /tmp/app-key)
aws secretsmanager put-secret-value --secret-id task-app/app-key --secret-string file:///tmp/app-key
rm /tmp/app-key
```

## AWSへのデプロイ（ecspresso）

1つの ECSタスクで nginx と PHP-FPM の2つのコンテナを動かす。土台は Terraform、アプリの動かし方は [ecspresso](https://github.com/kayac/ecspresso)（v3）で管理する。

| 場所 | 役割 |
|---|---|
| `docker/prod/` | 本番用イメージ。nginx が画面のファイルを返し、PHP の処理だけを PHP-FPM に渡す |
| `deploy/app.jsonnet` | アプリのタスク定義（どのイメージを、どの設定で動かすか） |
| `deploy/migrate.jsonnet` | マイグレーション用のタスク定義 |
| `deploy/service.jsonnet` | サービスの定義（いくつ、どのサブネットで動かすか） |

DBのパスワードと `APP_KEY` は、タスク定義に置き場所だけを書き、起動するときに ECS が Secrets Manager から読む。

### 初回

HTTPS がなくパスワードが暗号化されずに送られるので、開ける接続元を自分のIPアドレスだけにする。`terraform.tfvars` は Git に入れない。

```bash
# 1. 自分のIPアドレスを許可して、土台を作る
cd infra
echo "allowed_cidrs = [\"$(curl -4 -s https://checkip.amazonaws.com)/32\"]" > terraform.tfvars
terraform apply
cd ..
```

2. 上の「`APP_KEY` を入れる」を行う。

3. 下の「手元から更新」と同じ手順でデプロイする。

### 自動デプロイ（GitHub Actions）

`main` にマージすると、PHPUnit・Pint・E2E がすべて成功したあとに、イメージのプッシュ → マイグレーション → デプロイを自動で行う。設定は `.github/workflows/ci.yml` の `deploy` と `deploy/ci.sh`。

- 土台がないときは、デプロイを飛ばして成功扱いにする。土台を作ったあとにデプロイするには、下の「手元から更新」を行うか、`main` の最新の CI で「デプロイ」のジョブを再実行する。古い CI の再実行は、新しい版を上書きしないように止まる。
- `APP_KEY` が登録されていないときは、デプロイせずに失敗する。
- マイグレーションが失敗すると、デプロイに進まない。新しいタスクが起動に失敗し続けると、自動で前の版に戻り、ジョブは失敗になる。
- 結果は、実行結果の画面の「Summary」に出る。ログは誰でも読めるので、アプリのログとURLは出さない。URLは手元の `./deploy/url.sh` で確認する。
- 使う権限は `infra/bootstrap/github.tf` にあり、`main` からだけ使える。最初の1回だけ、次で作って GitHub の Secret に登録する。

```bash
terraform -chdir=infra/bootstrap apply
terraform -chdir=infra/bootstrap output -raw deploy_role_arn | gh secret set AWS_DEPLOY_ROLE_ARN
```

### 手元から更新

変更をコミットしてから、`task-app` のフォルダで実行する。

```bash
unset IMAGE_TAG                   # 前回の値が残っていると、古い版の名前で送ってしまう
./deploy/push.sh                  # イメージを作って ECR に送る
export IMAGE_TAG=$(git rev-parse --short=12 HEAD)   # どの版をデプロイするか
ecspresso --config deploy/ecspresso.yml run --task-def=deploy/migrate.jsonnet   # マイグレーション
ecspresso --config deploy/ecspresso.yml deploy
./deploy/url.sh                   # URLを表示する（デプロイのたびに変わる）
```

`IMAGE_TAG` はターミナルを閉じると消える。`IMAGE_TAG is not set` と出たら、`push.sh` が最後に表示した `export IMAGE_TAG=...` の行を実行する。送ったあとにコミットしていなければ、上の `export` の行でもよい。

新しいタスクが起動に失敗し続けると、自動で前の版に戻る。

### ログを見る

```bash
aws logs tail /ecs/task-app --since 10m                                   # すべて
aws logs tail /ecs/task-app --since 10m --log-stream-name-prefix nginx    # アクセスログ
aws logs tail /ecs/task-app --since 10m --log-stream-name-prefix app      # Laravel のエラー
```

### 困ったとき

- **画面が開かない**：自分のIPアドレスが変わっていることがある。手元の設定と GitHub の Secret の両方を直す。

  ```bash
  # task-app のフォルダで実行する
  echo "allowed_cidrs = [\"$(curl -4 -s https://checkip.amazonaws.com)/32\"]" > infra/terraform.tfvars
  terraform -chdir=infra apply
  sed -n 's/^allowed_cidrs *= *//p' infra/terraform.tfvars | gh secret set TF_ALLOWED_CIDRS
  ```

- **急に500エラーになった**：DBのパスワードが変わった可能性がある。RDS が7日ごとに自動で変えるが、ECS が値を読むのは起動するときだけなので、タスクを入れ替える。`ecspresso --config deploy/ecspresso.yml refresh`

### すべて消す

アプリが残っていると `terraform destroy` が失敗するので、先にアプリを消す。

```bash
ecspresso --config deploy/ecspresso.yml delete --terminate
cd infra && terraform destroy
```
