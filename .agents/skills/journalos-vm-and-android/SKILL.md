---
name: journalos-vm-and-android
description: >-
  Runbook for deploying JournalOS to the live test VM (root@192.168.33.170), backing up SQLite,
  running Pint/PHPStan/PHPUnit/Vite remotely, and building/publishing the JournalOS-Agent Android APK.
  Read whenever deploying, running tests on the VM, cleaning live data, or building the Android app.
---

# JournalOS Live VM & Android Agent Workflow

## 1. Environment Facts
- Local repos:
  - JournalOS: `/home/sub-zero/Progetti/journalos` (GitHub remote `danfossi` -> `https://github.com/danfossi/journalOS.git`, branch `main`)
  - JournalOS-Agent: `/home/sub-zero/Progetti/journalos-android` (GitHub remote `origin` -> `https://github.com/danfossi/journalOS-Agent.git`, branch `main`)
- Live Test VM: `root@192.168.33.170` (passwordless SSH)
  - Server path: `/root/projects/journalos`
  - Android path: `/root/projects/journalos-android`
  - Service: `journalos.service` serving HTTP on `:8000`
  - APK download URL: `http://192.168.33.170:8000/journalos-agent.apk`
  - DB path: `/root/projects/journalos/database/database.sqlite`
  - Local machine has NO `php` / `vendor/`; run PHP/Vite/Gradle commands on the VM.

## 2. Backup DB Before Any Live Data Mutation
```bash
ssh -o BatchMode=yes root@192.168.33.170 "cp /root/projects/journalos/database/database.sqlite /root/database.sqlite.backup-$(date +%Y%m%d-%H%M)"
```

## 3. Safe `rsync` to VM (NEVER Omit These Exclusions!)
```bash
rsync -avz --delete \
  --exclude='.git' --exclude='.env' --exclude='vendor' --exclude='node_modules' \
  --exclude='public/build' --exclude='public/journalos-agent.apk' \
  --exclude='database/database.sqlite*' \
  --exclude='storage/app/*' --exclude='storage/logs/*' --exclude='storage/framework/cache/*' \
  /home/sub-zero/Progetti/journalos/ root@192.168.33.170:/root/projects/journalos/
```

## 4. Build, Lint, Static Analysis & Test on VM
```bash
ssh -o BatchMode=yes root@192.168.33.170 "cd /root/projects/journalos && \
  php artisan optimize:clear && \
  npm run build && \
  vendor/bin/pint <changed-files> && \
  vendor/bin/phpstan analyse --memory-limit=1G <changed-files> && \
  DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --compact <test-files> && \
  php artisan view:cache && \
  systemctl restart journalos.service && systemctl is-active journalos.service"
```
Tip: if `pint` reformats files on the VM, `scp` them back to local before committing.

## 5. Android Agent Sync, Test, Build & Publish APK
```bash
rsync -avz --delete \
  --exclude='.git' --exclude='.gradle' --exclude='build' --exclude='app/build' --exclude='local.properties' \
  /home/sub-zero/Progetti/journalos-android/ root@192.168.33.170:/root/projects/journalos-android/

ssh -o BatchMode=yes root@192.168.33.170 "cd /root/projects/journalos-android && \
  ANDROID_HOME=/opt/android-sdk ./gradlew --no-daemon testDebugUnitTest assembleDebug && \
  cp app/build/outputs/apk/debug/app-debug.apk /root/projects/journalos/public/journalos-agent.apk && \
  sha256sum /root/projects/journalos/public/journalos-agent.apk"
```
Verify live download: `curl -sI http://192.168.33.170:8000/journalos-agent.apk | head -n 5` (`HTTP/1.1 200 OK`).
