#!/bin/bash
# GitHub Actions から、mainの新しい版をデプロイする（.github/workflows/ci.yml）
# ログは誰でも読めるので、アプリのログやURLは出さない
#   IMAGE_TAG=<コミットID> ./deploy/ci.sh
set -euo pipefail
cd "$(dirname "$0")/.."
: "${IMAGE_TAG:?}"
export AWS_REGION=ap-northeast-1 AWS_PAGER=

summary() {
    echo "$1"
    echo "$1" >> "${GITHUB_STEP_SUMMARY:-/dev/null}"
}

# 土台は使わないときに消している。権限の間違いなどで調べられなかったときは、飛ばさずに失敗する
cluster=$(aws ecs describe-clusters --clusters task-app --query 'clusters[0].status' --output text)
if [ "$cluster" != ACTIVE ]; then
    summary "AWSに土台がないので、デプロイを飛ばしました。"
    exit 0
fi

key=$(aws secretsmanager describe-secret --secret-id task-app/app-key --query 'VersionIdsToStages' --output text)
if [ "$key" = None ]; then
    summary "APP_KEY が登録されていないので、デプロイを止めました。docs/aws.md の「APP_KEY を入れる」を行ってから、このジョブを再実行してください。"
    exit 1
fi

echo "::group::イメージを作って、ECRに送る"
./deploy/push.sh
echo "::endgroup::"

echo "::group::マイグレーション"
if ! ecspresso --config deploy/ecspresso.yml run --task-def=deploy/migrate.jsonnet; then
    echo "::endgroup::"
    summary "マイグレーションが失敗したので、デプロイを止めました。前の版が動いたままです。原因は、手元で次を実行すると分かります: aws logs tail /ecs/task-app --since 1h --log-stream-name-prefix migrate"
    exit 1
fi
echo "::endgroup::"

if ! ecspresso --config deploy/ecspresso.yml deploy; then
    summary "デプロイが失敗しました。前の版があれば、自動で戻ります。原因は、手元で次を実行すると分かります: aws logs tail /ecs/task-app --since 1h"
    exit 1
fi
summary "デプロイしました: $IMAGE_TAG"
