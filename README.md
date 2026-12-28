# task-app

Laravel + Vue（Inertia）+ Docker で作る学習用のタスク管理アプリ。

## 使っている技術

| 分類 | 技術 |
|---|---|
| サーバー側 | PHP 8.4、Laravel 13、Inertia 3 |
| 画面 | Vue 3、Tailwind CSS 4、Vite 8 |
| データベース | MySQL 8.4 |
| 開発環境 | Docker Compose（WSL） |
| テスト・書式 | PHPUnit 12、Pint、Playwright |
| CI/CD | GitHub Actions、Claude（AIレビュー）、ecspresso 3 |
| AWS | ECS（Fargate）、ECR、RDS、Secrets Manager、CloudWatch Logs、S3 |
| AWSの管理 | Terraform |
| 本番のWebサーバー | nginx、PHP-FPM |

## 構成図

### AWS

土台は Terraform、アプリは ecspresso で管理する。ecspresso は、Terraform が作ったもののIDを S3 の `tfstate` から読む。

```mermaid
flowchart LR
    terraform["Terraform<br/>土台を作る"]
    ecspresso["ecspresso<br/>デプロイする"]
    push["deploy/push.sh<br/>イメージを作る"]
    user["ブラウザ"]

    subgraph aws["AWS"]
        s3[("S3<br/>tfstate")]
        ecr["ECR<br/>イメージ"]
        secrets["Secrets Manager<br/>DBのパスワード<br/>APP_KEY"]
        ecs["ECS（Fargate）<br/>nginx → PHP-FPM"]
        rds[("RDS<br/>MySQL")]
        logs["CloudWatch<br/>ログ"]
    end

    terraform -->|"作ったものを記録"| s3
    ecspresso -->|"IDを読む"| s3
    ecspresso -->|"タスクを入れ替え"| ecs
    push -->|"イメージを送る"| ecr
    user -->|"HTTP"| ecs
    ecr -->|"起動時に取得"| ecs
    secrets -->|"起動時に渡す"| ecs
    ecs -->|"読み書き"| rds
    ecs -->|"ログを送る"| logs
```

- Terraform は、S3 以外の図の中のもの（ECR、ECSクラスター、RDS、Secrets Manager、ログの置き場所）と、VPC などのネットワークを作る。S3 は `infra/bootstrap/` で別に作り、消さずに残す。
- ECS はパブリックサブネットに置き、許可した接続元だけが開ける。RDS はプライベートサブネットに置き、ECS からだけつながる。

### PRからデプロイまで

```mermaid
flowchart TB
    pr["PRを作る"]
    pr --> ci["CI<br/>PHPUnit、Pint<br/>E2E"]
    pr --> review["AIレビュー<br/>指摘をコメント"]
    pr -->|"infra/ を変えたとき"| plan["terraform plan<br/>結果をコメント"]
    ci -->|"成功が必須"| merge["main にマージ"]
    review -.->|"参考にする"| merge
    plan -.->|"参考にする"| merge
    merge --> mainci["もう一度 CI"]
    mainci -->|"すべて成功"| base{"土台がある？"}
    base -->|"ない"| skip["デプロイを飛ばす<br/>（成功扱い）"]
    base -->|"ある"| image["ECR に<br/>イメージを送る"]
    image --> migrate["マイグレーション"]
    migrate -->|"成功"| deploy["ecspresso で<br/>ECS にデプロイ"]
    migrate -->|"失敗"| stop["止める<br/>（前の版のまま）"]
```

点線は、失敗してもマージできるもの。土台があっても `APP_KEY` が未登録なら、イメージを送る前に失敗して止まる。`terraform apply` は自動では行わず、手元で実行する。

## 起動手順

Docker だけあれば動く（PHP・Composer・Node はコンテナの中で動かす）。

### 初回

```bash
git clone git@github.com:ryuya0820/task-app.git && cd task-app
cp .env.example .env
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate
docker compose up -d
```

### 2回目から

```bash
docker compose up -d      # 起動
docker compose stop       # 停止
```

- アプリ：http://localhost:8000 （タスクを使うには、右上の「ユーザー登録」から登録してログインする）
- `node` コンテナが `npm install` と Vite の開発サーバー（5173番）を動かすので、Vue ファイルの変更はすぐブラウザに反映される。初回は `npm install` が終わるまで少し待つ。
- 画面が真っ白なときは `docker compose logs node` を見る。
- 本番用のビルド：`docker compose exec node npm run build`

## E2Eテスト（Playwright）

ブラウザで実際に画面を操作して、ユーザー登録・ログイン・ログアウトと、タスクの登録・一覧・編集・削除を確かめる。Docker だけあれば動く。

```bash
./e2e/run.sh              # 準備・実行・後片付けをまとめて行う
./e2e/run.sh -g 削除      # 名前に「削除」を含むテストだけ実行
./e2e/run.sh --debug -g 全項目   # ブラウザを表示し、1操作ずつ進める
```

- 初回はブラウザ入りのイメージ（数GB）をダウンロードするので時間がかかる。
- どのテストを選んでも、最初にテスト用のユーザーを登録する `[setup]` が動く。`--debug` のときは、これを Inspector の「Resume」で先に進める。
- 専用のDBを使うので、開発用のタスクは変わらない。開発環境を起動したままでも、止めていても動く。
- `--debug` では Chrome と Playwright Inspector のウィンドウが出る。Inspector の「Step over」で1操作ずつ進み、`Ctrl + C` でやめる（Windows の WSL で確認）。
- 失敗すると、スクリーンショットとトレース（操作の記録）が `e2e/output/` に残る（次に実行すると消える）。
  - 結果のまとめ：`e2e/output/report/index.html` をブラウザで開く
  - トレース：`trace.zip` を https://trace.playwright.dev に読み込ませると、1操作ずつ画面を見られる

## 自動テスト（GitHub Actions）

PR を作るかプッシュすると、PHPUnit・Pint・E2E が自動で実行される。`main` に変更が入ったときも実行される。設定は `.github/workflows/ci.yml`。

- 結果は PR の画面の下のほうに出る。失敗したものの名前を押すと、ログを見られる。
- 失敗したときは、同じものを手元で実行して調べる。

| 失敗したもの | 手元で実行するコマンド |
|---|---|
| PHPUnit | `docker compose exec app php artisan test` |
| Pint | `docker compose exec app vendor/bin/pint`（書式を自動で直す。直したらコミットする） |
| E2E | `./e2e/run.sh` |

- E2E が失敗したときは、実行結果のページ（Summary）の一番下にある「Artifacts」から `e2e-output` をダウンロードすると、スクリーンショットとトレースを見られる（7日で消える）。

## AIレビュー（GitHub Actions）

PR を作ると、AI（Claude）が変更を読んで、問題点を PR にコメントする。設定は `.github/workflows/ai-review.yml`。

- 実行されるのは、PR を作ったときと、下書きを解除したときだけ。プッシュでは実行されない。
- もう一度見てほしいときは、PR に `ai-review` ラベルを付ける（ラベルは自動で外れる）。
- AI はファイルを読むだけで、コードの変更・マージ・承認はできない。間違った指摘もあるので、直すかどうかは自分で決める。
- 失敗しても、マージはできる。
- Claude の契約の利用枠を使う。

使うには、契約のトークンを登録する。トークンはパスワードと同じなので、ファイルやチャットに貼らない。

```bash
claude setup-token                          # ブラウザで承認すると、トークンが表示される
gh secret set CLAUDE_CODE_OAUTH_TOKEN       # 入力を求められたら、トークンを貼り付ける
```

## AWSの構成（Terraform）

`infra/` に、AWSに作るものを Terraform で書いている。Terraform と AWS CLI は、コンテナではなく WSL に直接入れて使う。アプリ自体は、この土台の上に ecspresso でデプロイする（次の章）。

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

GitHub の Secret を2つ使う。自分のIPアドレスが変わったら、`TF_ALLOWED_CIDRS` も登録し直す。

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
./deploy/push.sh                  # イメージを作って ECR に送る
export IMAGE_TAG=...              # push.sh の最後に表示された行を実行する
ecspresso --config deploy/ecspresso.yml run --task-def=deploy/migrate.jsonnet   # マイグレーション
ecspresso --config deploy/ecspresso.yml deploy
./deploy/url.sh                   # URLを表示する（デプロイのたびに変わる）
```

新しいタスクが起動に失敗し続けると、自動で前の版に戻る。

### ログを見る

```bash
aws logs tail /ecs/task-app --since 10m                                   # すべて
aws logs tail /ecs/task-app --since 10m --log-stream-name-prefix nginx    # アクセスログ
aws logs tail /ecs/task-app --since 10m --log-stream-name-prefix app      # Laravel のエラー
```

### 困ったとき

- **画面が開かない**：自分のIPアドレスが変わっていることがある。初回の手順1をもう一度行う。
- **急に500エラーになった**：DBのパスワードが変わった可能性がある。RDS が7日ごとに自動で変えるが、ECS が値を読むのは起動するときだけなので、タスクを入れ替える。`ecspresso --config deploy/ecspresso.yml refresh`

### すべて消す

アプリが残っていると `terraform destroy` が失敗するので、先にアプリを消す。

```bash
ecspresso --config deploy/ecspresso.yml delete --terminate
cd infra && terraform destroy
```

## 環境構築メモ（WSL + Docker）

次に新しいPCで環境を作るとき用の手順メモ。

### 1. WSLにUbuntuを入れる（PowerShell）

```powershell
wsl -l -v                    # 入っているLinuxを確認（docker-desktop だけなら作業用がない）
wsl --install -d Ubuntu      # 作業用のUbuntuを入れる（ユーザー名・パスワードを決める）
wsl --set-default Ubuntu     # 標準をUbuntuにする
```

- `docker-desktop` は Docker Desktop が裏で使う Linux。人が作業する場所ではない。
- VS Code は左下の青いボタン →「ディストリビューションを使用してWSLに接続」→ Ubuntu。
- コードは OneDrive の中に置かない（vendor・node_modules の同期で重くなる）。WSL の中（`~/dev`）に置くとDockerも速い。

### 2. Docker Desktop と Ubuntu をつなぐ

- Docker Desktop 右上の歯車 →「Resources」→「WSL integration」→ Ubuntu をオン →「Apply & restart」
- つないだあとは VS Code のターミナルを開き直す（開き直さないと `docker.sock` の Permission denied が出る）
- 確認：`docker -v`
- Docker のログインで「既存のアカウントがある」エラーが出たら、Google/GitHub ボタンではなくメールとパスワードで一度ログインする。

### 3. PHPを入れずにLaravelを作る

```bash
mkdir ~/dev && cd ~/dev
docker run --rm -v $(pwd):/app -w /app composer create-project laravel/laravel task-app
sudo chown -R $USER:$USER task-app   # コンテナで作るとrootの持ち物になるので自分に変える
```

| 部分 | 意味 |
|---|---|
| `docker run` | コンテナを起動する |
| `--rm` | 終わったらコンテナを自動で消す |
| `-v $(pwd):/app` | 今のフォルダとコンテナ内の `/app` をつなぐ（作ったものが手元に残る） |
| `-w /app` | コンテナ内で `/app` に移動してから作業する |
| `composer` | 使うイメージ（PHPとComposerが入った公式イメージ） |
| `create-project laravel/laravel task-app` | Composerに Laravel を task-app という名前で作らせる |

### 4. Gitの初期設定と最初のコミット

```bash
cd task-app
git config --global user.name "名前"
git config --global user.email "GitHubに登録しているメールアドレス"
git init
git add .
git commit -m "first commit"
```

### 5. GitHubにSSHでつなぐ

```bash
ssh-keygen -t ed25519 -C "GitHubのメールアドレス"   # 質問は全部Enter
cat ~/.ssh/id_ed25519.pub                           # 表示された1行をコピー
```

- GitHub 右上のアイコン →「Settings」→「SSH and GPG keys」→「New SSH key」に貼り付け（タイトル例：WSL Ubuntu）
- 接続確認：`ssh -T git@github.com`
  - 「Are you sure you want to continue connecting」には `yes` と3文字打つ（Enterだけだと Host key verification failed になる）
  - `Hi ○○!` と出れば成功
- トークン方式より SSH のほうが楽（有効期限がない）

### 6. GitHubのリポジトリにプッシュ

GitHub のリポジトリは README・.gitignore・ライセンスなしの空で作っておく。

```bash
git remote add origin git@github.com:ユーザー名/task-app.git   # 「Code」→「SSH」のURL
git branch -M main          # 今のブランチ名を main に変える（新しく作るのではない）
git push -u origin main     # -u を付けたので次からは git push / git pull だけでよい
```