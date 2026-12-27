#!/bin/sh
# 本番用のイメージをビルドして、ECRにプッシュする。タグはGitのコミットID
#   ./deploy/push.sh
set -eu
cd "$(dirname "$0")/.."

if [ -z "${IMAGE_TAG:-}" ]; then
    # コミットしていない変更が入ると、コミットIDから中身が分からなくなる
    if [ -n "$(git status --porcelain)" ]; then
        echo "コミットしていない変更があります。コミットしてから実行してください。" >&2
        exit 1
    fi
    IMAGE_TAG=$(git rev-parse --short=12 HEAD)
fi

region=ap-northeast-1
registry=$(aws sts get-caller-identity --query Account --output text).dkr.ecr.$region.amazonaws.com

docker build --platform linux/amd64 -f docker/prod/Dockerfile --target app -t "$registry/task-app:$IMAGE_TAG" .
docker build --platform linux/amd64 -f docker/prod/Dockerfile --target nginx -t "$registry/task-app-nginx:$IMAGE_TAG" .

aws ecr get-login-password --region $region | docker login --username AWS --password-stdin "$registry"
docker push "$registry/task-app:$IMAGE_TAG"
docker push "$registry/task-app-nginx:$IMAGE_TAG"

echo
echo "プッシュしました。続けてデプロイするには、先に次を実行します:"
echo "export IMAGE_TAG=$IMAGE_TAG"
