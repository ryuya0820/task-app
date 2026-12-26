---
name: write-tests
description: task-app の PHPUnit テストを追加・実行し、失敗の原因を調べる。「テスト書いて」「テストして」「テストが落ちる」など、実装の動作をテストで確かめるときに使う。
argument-hint: "[テスト対象 または Issue番号（省略時は現在の変更）]"
---

# テスト

対象: $ARGUMENTS

指定がなければ、現在のブランチの変更（`git diff main` と、`git status` に出る未追跡ファイル）を対象にする。

## 手順

1. **ケースを洗い出す。** Issue の完了条件と変更コードを読み、既存テストで足りないものを挙げる。
   - 正常系: レスポンスと、DB に保存された結果
   - 入力エラー: 必須、文字数の上限ちょうどと超過、不正な値
   - 権限: 未ログイン、他人のデータの表示・更新・削除
   - 不具合修正: 修正前なら失敗する再現テスト
2. **書く。** `docker compose exec -T app php artisan make:test TaskStoreTest`（単体テストは `--unit`）で作る。
3. **対象だけ実行し、最後に全体を実行する。**

   ```bash
   docker compose exec -T app php artisan test --filter=TaskStoreTest
   docker compose exec -T app php artisan test
   docker compose exec -T app vendor/bin/pint --dirty
   ```

4. **テストが本当に効いているか確かめる。** 重要なケースは期待値を一時的に変えるなどして失敗することを確認し、必ず元に戻す。
5. **報告する。** 追加したケース、実行結果（件数）、テストしていない部分とその理由。

## 書き方

- Pest ではなく PHPUnit のクラス形式。メソッド名は既存に合わせて `test_guest_cannot_create_task` のような英語のスネークケース。
- 基本は HTTP リクエストから確かめる Feature テスト。DB を使わない計算などのロジックだけ Unit テストにする。
- DB を使うテストには `RefreshDatabase` を付け、データはファクトリで作る。
- 1テストで1つの振る舞いを確かめる。ステータスコードだけでなく `assertDatabaseHas`、`assertSessionHasErrors` などで結果も確かめる。
- 現在時刻に左右されるもの（期限切れなど）は `$this->travelTo(...)` で固定する。

## 失敗したとき

- 原因が実装とテストのどちらにあるかを、仕様をもとに判断する。通すために期待値を実装に合わせたり、テストを消したり skip したりしない。
- 実装側の不具合なら内容を報告する。明らかな小さいミスは直してよいが、直したことを必ず伝える。
- テストはメモリ上の SQLite、開発環境は MySQL で動く。MySQL 固有の SQL や型の違いが原因のこともある。
