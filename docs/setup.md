# 新しいPCの準備（WSL + Docker）

次に新しいPCで環境を作るとき用の手順メモ。

このアプリを新しいPCで動かすときは、1・2と、4の `git config`、5を行ってから、[README の起動手順](../README.md#起動手順)に進む。AWSも使うなら7も行う。3・6と、4の残りは、新しいアプリを一から作るときの手順。

## 1. WSLにUbuntuを入れる（PowerShell）

```powershell
wsl -l -v                    # 入っているLinuxを確認（docker-desktop だけなら作業用がない）
wsl --install -d Ubuntu      # 作業用のUbuntuを入れる（ユーザー名・パスワードを決める）
wsl --set-default Ubuntu     # 標準をUbuntuにする
```

- `docker-desktop` は Docker Desktop が裏で使う Linux。人が作業する場所ではない。
- VS Code は左下の青いボタン →「ディストリビューションを使用してWSLに接続」→ Ubuntu。
- コードは OneDrive の中に置かない（vendor・node_modules の同期で重くなる）。WSL の中（`~/dev`）に置くとDockerも速い。

## 2. Docker Desktop と Ubuntu をつなぐ

- Docker Desktop 右上の歯車 →「Resources」→「WSL integration」→ Ubuntu をオン →「Apply & restart」
- つないだあとは VS Code のターミナルを開き直す（開き直さないと `docker.sock` の Permission denied が出る）
- 確認：`docker -v`
- Docker のログインで「既存のアカウントがある」エラーが出たら、Google/GitHub ボタンではなくメールとパスワードで一度ログインする。

## 3. PHPを入れずにLaravelを作る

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

## 4. Gitの初期設定と最初のコミット

```bash
cd task-app
git config --global user.name "名前"
git config --global user.email "GitHubに登録しているメールアドレス"
git init
git add .
git commit -m "first commit"
```

## 5. GitHubにSSHでつなぐ

```bash
ssh-keygen -t ed25519 -C "GitHubのメールアドレス"   # 質問は全部Enter
cat ~/.ssh/id_ed25519.pub                           # 表示された1行をコピー
```

- GitHub 右上のアイコン →「Settings」→「SSH and GPG keys」→「New SSH key」に貼り付け（タイトル例：WSL Ubuntu）
- 接続確認：`ssh -T git@github.com`
  - 「Are you sure you want to continue connecting」には `yes` と3文字打つ（Enterだけだと Host key verification failed になる）
  - `Hi ○○!` と出れば成功
- トークン方式より SSH のほうが楽（有効期限がない）

## 6. GitHubのリポジトリにプッシュ

GitHub のリポジトリは README・.gitignore・ライセンスなしの空で作っておく。

```bash
git remote add origin git@github.com:ユーザー名/task-app.git   # 「Code」→「SSH」のURL
git branch -M main          # 今のブランチ名を main に変える（新しく作るのではない）
git push -u origin main     # -u を付けたので次からは git push / git pull だけでよい
```

## 7. AWSで使う道具を入れる

デプロイや `infra/` の変更をしないなら、なくてもよい。

### Terraform と GitHub CLI（`gh`）

```bash
sudo apt update && sudo apt install -y curl gpg unzip lsb-release

curl -fsSL https://apt.releases.hashicorp.com/gpg | sudo gpg --dearmor -o /usr/share/keyrings/hashicorp-archive-keyring.gpg
echo "deb [arch=$(dpkg --print-architecture) signed-by=/usr/share/keyrings/hashicorp-archive-keyring.gpg] https://apt.releases.hashicorp.com $(lsb_release -cs) main" | sudo tee /etc/apt/sources.list.d/hashicorp.list

sudo mkdir -p -m 755 /etc/apt/keyrings
curl -fsSL https://cli.github.com/packages/githubcli-archive-keyring.gpg | sudo tee /etc/apt/keyrings/githubcli-archive-keyring.gpg > /dev/null
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/githubcli-archive-keyring.gpg] https://cli.github.com/packages stable main" | sudo tee /etc/apt/sources.list.d/github-cli.list

sudo apt update && sudo apt install -y 'terraform=1.17.3-*' gh
```

### AWS CLI と ecspresso

ほかのフォルダにファイルを残さないよう、`/tmp` で作業する。

```bash
cd /tmp
curl -fsSL https://awscli.amazonaws.com/awscli-exe-linux-x86_64.zip -o awscliv2.zip
unzip -q awscliv2.zip && sudo ./aws/install
rm -rf aws awscliv2.zip

curl -fsSLO https://github.com/kayac/ecspresso/releases/download/v3.0.1/ecspresso_3.0.1_linux_amd64.tar.gz
tar xzf ecspresso_3.0.1_linux_amd64.tar.gz ecspresso
sudo install ecspresso /usr/local/bin/
rm ecspresso ecspresso_3.0.1_linux_amd64.tar.gz
```

### 確認とログイン

```bash
terraform version && aws --version && ecspresso version && gh --version
gh auth login        # GitHub にログインする（ブラウザで承認する）
aws configure        # アクセスキーを入れる。リージョンは ap-northeast-1
aws sts get-caller-identity   # つながったかを確認
```

- アクセスキーは、AWSの画面の「IAM」で自分用のユーザーに作る。パスワードと同じなので、Git やチャットに貼らない。
- Terraform は GitHub Actions でも 1.17.3 を使っている。版を変えるときは、上のコマンドと `.github/workflows/terraform.yml` をそろえる。ecspresso（v3.0.1）は `.github/workflows/ci.yml` とそろえる。
