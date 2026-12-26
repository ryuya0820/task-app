---
name: implement-issue
description: task-app の GitHub Issue をもとに、ブランチを切って機能追加や不具合修正を実装する。「Issue #12 を実装して」「#3 やって」など、Issue や決まった仕様をコードにするときに使う。
argument-hint: "[Issue番号 または 実装内容]"
---

# 実装

対象: $ARGUMENTS

## 手順

1. **仕様を読む。** 番号なら `gh issue view <番号> && gh issue view <番号> --comments` を実行する（`--comments` だけでは本文が出ない）。`gh` が使えなければ、Issue の本文を貼ってもらう。番号だけから内容を推測しない。「未決事項」が残っていて実装が変わる場合は、先に質問する。
2. **ブランチを切る。** `git status` で未コミットの変更を確認し、あれば勝手に退避・破棄せずユーザーに聞く。なければ:

   ```bash
   git switch main && git pull --ff-only
   git switch -c feature/<番号>-<英語の短い名前>   # 不具合修正は fix/
   ```

   すでにその Issue 用のブランチにいるなら、そのまま続ける。
3. **方針を伝える。** 変更するファイルと理由を数行で示す。新しいパッケージの追加や既存テーブルの変更など、後戻りしにくいものがあれば了承を得てから進める。
4. **実装する。** 完了条件を満たす最小限の変更にする。関係ないリファクタリングはせず、気づいた点は最後に報告する。
5. **確認する。**

   ```bash
   docker compose exec -T app php artisan migrate      # マイグレーションを追加したとき
   docker compose exec -T app vendor/bin/pint --dirty
   docker compose exec -T app php artisan test
   ```

6. **報告する。** 完了条件ごとの対応状況、変更したファイルと役割、できなかったこと。学習用のアプリなので、初めて出てくる Laravel / Vue の仕組みには「なぜこう書くか」を一言添える。

コミットとプッシュは、頼まれるまでしない。次の手順として `/write-tests`、`/review-changes` を案内する。

## このプロジェクトの決まり

- PHP / Composer / artisan は必ず `docker compose exec -T app` 経由で実行する。コンテナが止まっていれば `docker compose up -d`。
- ファイルの雛形は `php artisan make:...` で作る（例: `make:model Task -mf`、`make:request StoreTaskRequest`）。
- 入力チェックはフォームリクエスト、「自分のデータだけ操作できる」などの権限はポリシーに書く。
- main に入ったマイグレーションは編集せず、新しいマイグレーションを追加する。
- `migrate:fresh`、`migrate:refresh`、`db:wipe`、`docker compose down -v` は開発DBのデータを消すので、了承なしに実行しない。
- 画面は Vue + Inertia で作る方針。まだ導入されていなければ（`composer.json` と `package.json` で確認）、ついでに導入せず、どうするか聞く。Node も `app` コンテナには入っていない。
