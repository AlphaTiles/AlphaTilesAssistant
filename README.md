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

The Export page can queue a debug APK for testing. Run `docker compose up -d --build android-build-worker` alongside the application and run the Laravel migrations (including the jobs table). The worker uses the checked-in `AndroidBuild` project, Android SDK 34 and Java 17; its first build downloads Gradle and dependencies and may take several minutes. The worker must share `src/storage` and the database with the web application. Builds use the language pack's App ID and game name, and the ZIP export supplies its Android resources. The APK and status are stored privately under `src/storage/app/android-builds`; operators should arrange retention cleanup for old files. Build failures are recorded in the Laravel log.

The checked-in Android project comes from the 2023 build branch and is older than the separate AlphaTiles repository. These are debug-signed test APKs, not release APKs for publishing; the legacy project's Firebase integration is disabled. Update and test the Android source before relying on newer game functionality. Keep the database queue's 2100-second retry interval longer than the 1860-second worker timeout.
