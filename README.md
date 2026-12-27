# task-app

Laravel + Vue（Inertia）+ Docker で作る学習用のタスク管理アプリ。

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

## AWSの構成（Terraform）

`infra/` に、AWSに作るものを Terraform で書いている。Terraform と AWS CLI は、コンテナではなく WSL に直接入れて使う。アプリをAWSで動かすための土台だけで、アプリはまだ動かない。

| ファイル | 作るもの |
|---|---|
| `network.tf` | VPC、サブネット（2つのAZにパブリックとプライベートを1つずつ）、インターネットゲートウェイ |
| `security_groups.tf` | 通信の許可。RDS には、ECSタスクからの3306番だけがつながる |
| `ecr.tf` | アプリのイメージの置き場所。新しい10個だけ残る |
| `rds.tf` | MySQL 8.4（`db.t4g.micro`）。パスワードは RDS が作り、Secrets Manager に入る |
| `ecs.tf` | ECSクラスター |
| `secrets.tf` | `APP_KEY` の入れ物。値は手で入れる |

NATゲートウェイは固定料金がかかるので使わない。ECSタスクはパブリックサブネットに置き、パブリックIPでインターネットに出る。

```bash
aws sts get-caller-identity   # どのAWSアカウントで操作するかを確認
cd infra
terraform init                # 最初の1回と、プロバイダーの版を変えたとき
terraform plan                # 何が作られ、変わり、消えるかを確認（AWSは変わらない）
terraform apply               # AWSに反映（内容を確認して yes と打つ）
terraform destroy             # 作ったものをすべて消す（内容を確認して yes と打つ）
```

- 動かし続けると、1か月で約22ドルかかる（2026年12月時点。無料枠と税は含まない）。ほとんどは RDS なので、使わないときは `terraform destroy` で消す。
- `terraform destroy` をすると、RDS のデータも ECR のイメージも残らない。
- `terraform.tfstate` は、Terraform が何を作ったかの記録。消すと作ったものを管理できなくなる。秘密情報が入ることがあるので、Git には入れない。
- `.terraform.lock.hcl` は、プロバイダーの版をそろえるためのファイルなので、Git に入れる。

### `APP_KEY` を入れる

`terraform apply` のあとに1回だけ行う。`destroy` で消すと、次に作ったときにもう一度必要になる。開発環境とは別の値を作り、画面に出さずにそのまま入れる。

```bash
# task-app のフォルダで実行する
(umask 077; docker compose exec -T app php artisan key:generate --show --no-ansi | tr -d '\r\n' > /tmp/app-key)
aws secretsmanager put-secret-value --secret-id task-app/app-key --secret-string file:///tmp/app-key
rm /tmp/app-key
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