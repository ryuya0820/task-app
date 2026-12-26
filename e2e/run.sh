#!/bin/sh
# E2Eテストの準備・実行・後片付けをまとめて行う。引数は playwright test に渡る。
#   ./e2e/run.sh
#   ./e2e/run.sh -g 削除
#   ./e2e/run.sh --debug -g 全項目   # ブラウザを表示し、1操作ずつ進める
set -eu
cd "$(dirname "$0")/.."

E2E_UID=$(id -u)
E2E_GID=$(id -g)
export E2E_UID E2E_GID

compose() {
    docker compose -p task-app-e2e -f compose.e2e.yaml "$@"
}

# ブラウザのウィンドウを出すときは、コンテナから画面（WSLg）につなぐ
display_options=
for arg in "$@"; do
    case "$arg" in
        --debug | --headed)
            if [ -z "${DISPLAY:-}" ]; then
                echo "DISPLAY が設定されていないため、ウィンドウを表示できません。" >&2
                exit 1
            fi
            display_options="-e DISPLAY=$DISPLAY -v /tmp/.X11-unix:/tmp/.X11-unix"
            ;;
    esac
done

# 先に作っておかないと、Docker が root の持ち物として作ってしまう
mkdir -p e2e/output

# 途中で失敗しても、E2E用のコンテナだけは片付ける
trap 'compose down --remove-orphans >/dev/null 2>&1' EXIT
trap 'exit 130' INT TERM

compose build --quiet app-base laravel playwright
if ! compose up -d --no-build --wait laravel; then
    compose logs laravel db
    exit 1
fi
# shellcheck disable=SC2086 # オプションごとに分けて渡すため、引用符で囲まない
compose run --rm --no-deps $display_options playwright npx playwright test "$@"
