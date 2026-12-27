#!/bin/sh
# 動いているアプリのURLを表示する。パブリックIPはデプロイのたびに変わる
set -eu
export AWS_REGION=ap-northeast-1 AWS_PAGER=

tasks=$(aws ecs list-tasks --cluster task-app --service-name task-app --desired-status RUNNING --query 'taskArns[]' --output text)
if [ -z "$tasks" ]; then
    echo "動いているタスクがありません。" >&2
    exit 1
fi

# shellcheck disable=SC2086 # 複数あるときに分けて渡すため、引用符で囲まない
enis=$(aws ecs describe-tasks --cluster task-app --tasks $tasks \
    --query 'tasks[].attachments[].details[?name==`networkInterfaceId`].value[]' --output text)
# shellcheck disable=SC2086
for ip in $(aws ec2 describe-network-interfaces --network-interface-ids $enis \
    --query 'NetworkInterfaces[].Association.PublicIp' --output text); do
    echo "http://$ip"
done
