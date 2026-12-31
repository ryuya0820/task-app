# task-app

Laravel + Vue（Inertia）+ Docker で作る学習用のタスク管理アプリ。

ユーザー登録とログインをして使う。一覧には全員のタスクが出るが、編集と削除ができるのは作成者だけ。

| 文書 | 内容 |
|---|---|
| この README | 概要、構成図、起動手順、テスト |
| [docs/aws.md](docs/aws.md) | AWSの土台、デプロイ、ログの見方、消し方 |
| [docs/setup.md](docs/setup.md) | 新しいPCの準備、道具の入れ方 |

## 使っている技術

| 分類 | 技術 |
|---|---|
| サーバー側 | PHP 8.4、Laravel 13、Inertia 3 |
| 画面 | Vue 3、Tailwind CSS 4、Vite 8 |
| データベース | MySQL 8.4 |
| MCPサーバー | laravel/mcp 1 |
| AIの提案 | Ollama（`gemma4:12b`）。手元の開発環境だけで使う |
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

Docker だけあれば動く（PHP・Composer・Node はコンテナの中で動かす）。新しいPCでは、先に [docs/setup.md](docs/setup.md) を行う。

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

## 優先度のAI提案（Ollama）

タスクの登録・編集画面で「AIに提案してもらう」を押すと、手元のPCで動くAIが、優先度（高・中・低）と理由を提案する。提案は選択欄に入るだけなので、変えてから保存できる。使わなくても、ほかの機能は動く。

1. PCに [Ollama](https://ollama.com/) を入れて起動し、モデル（約8GB）をダウンロードする。

   ```bash
   ollama pull gemma4:12b
   ```

2. `.env` に次の2行があることを確かめる（`.env.example` からコピーした場合は入っている）。

   ```
   OLLAMA_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=gemma4:12b
   ```

- `host.docker.internal` は、コンテナから見た「Dockerを動かしているPC」のこと。`localhost` と書くと、コンテナ自身を指してしまう。
- モデルの読み込みが必要な初回は、返事が遅い。60秒待っても返事がなければエラーになる。
- 開発用のサーバーは1つずつ処理するので、提案を待つ間は、ほかの画面の表示も待たされる。
- 「提案を受け取れませんでした」と出たら、`storage/logs/laravel.log` に原因が残っている。
- `OLLAMA_URL` を空にするとボタンが出なくなる。AWSでは設定していないので、ボタンは出ない。

## Claude Codeからタスクを使う（MCP）

Claude Code に話しかけて、タスクの一覧を見たり、登録したりできる。MCP は、AIのアプリから外の機能を呼ぶための共通の決まり。

1. `docker compose up -d` で起動しておく。
2. このフォルダで `claude` を起動する。初回は、`.mcp.json` にある `tasks` を使ってよいか聞かれるので許可する。
3. タスクを登録するには、`.env` の `MCP_USER_EMAIL` に、登録済みの自分のメールアドレスを入れる。登録したタスクの作成者になる。変えたら `/mcp` でつなぎ直す。
4. 「未着手のタスクを見せて」「牛乳を買うタスクを、期限は明日で登録して」のように頼む。

- つながらないときは、Claude Code で `/mcp` を開いて状態を見る。コンテナを後から起動したときや、`app/Mcp/` のコードを変えたときは、そこでつなぎ直す。
- できるのは一覧（新しい順に100件まで、状態で絞り込める）と登録だけ。編集と削除はできない。
- 手元のPCの中だけで動き、ログインはいらない。ネットワークからは使えない。一覧には、他人のタスクの説明も含まれる。
- 一覧の内容は Claude に送られる。ほかの人が書いたタスクにAIへの指示が紛れている可能性もあるので、登録などの許可を求められたら内容を見てから許可する。

## E2Eテスト（Playwright）

ブラウザで実際に画面を操作して、ユーザー登録・ログイン・ログアウトと、タスクの登録・一覧・編集・削除、優先度の提案を確かめる。Docker だけあれば動く。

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
