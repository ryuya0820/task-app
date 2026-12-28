#!/bin/sh
# terraform plan の結果を、PRのコメント用の一覧にする
#   terraform show -json tfplan | ./plan-summary.sh
# リポジトリは公開なので、値は出さず、名前と操作だけを出す。名前に入るIPアドレスは伏せる
set -eu

jq -r '
  def symbol:
    if . == ["create"] then "追加"
    elif . == ["update"] then "変更"
    elif . == ["delete"] then "削除"
    elif . == ["forget"] then "管理から外す"
    else "作り直し" end;
  def changed_names:
    (.before // {}) as $b | (.after // {}) as $a | (.after_unknown // {}) as $u
    | [($b + $a + $u) | keys[] | select($b[.] != $a[.] or ($u[.] == true))] | join(", ");

  [.resource_changes[]? | select(.mode == "managed" and .change.actions != ["no-op"])
    | {kind: (.change.actions | symbol), address, change}] as $changes
  | if ($changes | length) == 0 then "変更はありません。"
    else
      (["追加", "変更", "作り直し", "削除", "管理から外す"]
        | map(. as $kind | "\($kind) \([$changes[] | select(.kind == $kind)] | length)") | join(" ／ ") | "**\(.)**"),
      "",
      (if any($changes[]; .kind == "削除" or .kind == "作り直し") then "⚠️ 消えるものがあります。\n" else empty end),
      "| 操作 | 名前 | 変わる項目 |",
      "|---|---|---|",
      ($changes | sort_by({"削除": 0, "作り直し": 1, "変更": 2, "追加": 3, "管理から外す": 4}[.kind])[]
        | "| \(.kind) | `\(.address)` | \(if .kind == "変更" or .kind == "作り直し" then .change | changed_names else "" end) |")
    end
' | sed -E 's/([0-9]{1,3}\.){3}[0-9]{1,3}/***/g; s/[0-9]{12}/***/g'
