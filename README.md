# Alpha Tiles Data Setup

Rename .env.example to .env

Install Docker. 

In the Docker settings -> Resources -> File sharing -> add the path to where you saved the project.

Run the following commands in the terminal in the root of your project:

```
$ docker-compose up -d
$ docker exec alphatilesassistant_app_1 composer install
$ cp src/.env.example src/.env
$ docker exec alphatilesassistant_app_1 php artisan key:generate
$ cd src
$ npm install
$ npm run dev
```

Go to http://localhost:8800/ 

## Android APK builds

The Export page can queue a debug APK for testing. Run `docker compose up -d --build android-build-worker` alongside the application and run the Laravel migrations (including the jobs table). The worker uses the checked-in `AndroidBuild` project, Android SDK 37 and Java 17; its first build downloads Gradle and dependencies and may take several minutes. The worker must share `src/storage` and the database with the web application. Builds use the language pack's App ID and game name, and the ZIP export supplies its Android resources. A short App ID becomes `org.alphatilesapps.alphatiles.blue.<App ID>` unless a matching Google Services file supplies the full package name. The APK and status are stored privately under `src/storage/app/android-builds`; operators should arrange retention cleanup for old files. Build failures are recorded in the Laravel log.

The checked-in Android project is based on AlphaTiles commit `cafde3ca25e8935ab0618cfffc54a8206d81caa7` (version 4.0.0). The APK worker adapts exported game data to version 4's column order and percentage-based accuracy; the regular ZIP export retains its existing format. These are debug-signed test APKs, not release APKs for publishing. Firebase is enabled when the language pack includes a matching `google-services.json`; otherwise it is omitted. Keep the database queue's 2100-second retry interval longer than the 1860-second worker timeout.
