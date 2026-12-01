# Face Attendance – Android APK + Hostinger PHP API

This repository contains the web app packaged as an Android app using Capacitor. The PHP API and MySQL database remain hosted on your HTTPS hosting account; GitHub Actions builds the Android APK.

## 1. Configure the backend

1. Create/select your MySQL database in Hostinger hPanel.
2. Open phpMyAdmin and run `database.sql` in that database.
3. Edit `api.php` and replace `YOUR_DATABASE_NAME`, `YOUR_DATABASE_USER`, and `YOUR_DATABASE_PASSWORD` with your Hostinger database details.
4. Upload `api.php` to a folder on your Hostinger site, for example `public_html/face/api.php`.
5. Make sure the API is accessible through HTTPS.

## 2. Configure the app

Edit `config.js` and set `API_URL` to the full HTTPS URL of your uploaded API, for example:

`https://your-domain.com/face/api.php`

Do not put database credentials in `config.js` or any frontend file.

## 3. Upload to GitHub

Upload the contents of this folder to the root of a GitHub repository. Keep `.github/workflows/build-apk.yml` in that exact location. Do not upload real passwords, `.env` files, signing keys, or private biometric data.

## 4. Build and download the APK

1. In GitHub, open the repository and select **Actions**.
2. Select **Build Face Attendance APK**.
3. Click **Run workflow** (or push a commit to the `main` branch).
4. Wait until the workflow is green.
5. Open the completed workflow run and download the `face-attendance-debug-apk` artifact.
6. Extract the downloaded ZIP; it contains `app-debug.apk`.

This is a debug APK for testing. A Play Store release requires a separately configured signed release build.

## Important notes

- Camera access requires Android camera permission and a real device. Test on a physical Android phone.
- Face models are loaded from a public CDN, so the phone needs internet access.
- The API uses face descriptors as biometric data. Use HTTPS, restrict access to the database, obtain users' consent, and follow applicable privacy requirements.
- The face comparison threshold in `api.php` is currently `0.5`; test it with real users and lighting conditions before relying on it for attendance.
- The app currently provides user registration, user login, and one attendance record per user per day. It does not include an admin dashboard.
