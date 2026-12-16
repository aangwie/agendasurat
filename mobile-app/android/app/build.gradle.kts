plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

android {
    namespace = "id.go.agendasurat.mobile"
    // flutter_local_notifications 23 membutuhkan compileSdk 37.
    compileSdk = 37
    ndkVersion = flutter.ndkVersion

    compileOptions {
        // Diperlukan flutter_local_notifications (Java 8+ API desugaring).
        isCoreLibraryDesugaringEnabled = true
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "id.go.agendasurat.mobile"
        // Rilis menyasar Android 7+; flutter_secure_storage juga butuh API 23+.
        minSdk = maxOf(flutter.minSdkVersion, 24)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    buildTypes {
        release {
            // Aplikasi internal: gunakan signing debug agar APK rilis dapat
            // dipasang tanpa keystore. Ganti dengan keystore resmi bila perlu.
            signingConfig = signingConfigs.getByName("debug")
        }
    }

    // Lint AGP gagal karena bug internal (CommentDetector) saat menganalisis
    // image_picker_android dengan compileSdk 37. Pemeriksaan tetap dijalankan
    // lewat `flutter analyze`; lewati lint rilis agar build APK tidak gagal.
    lint {
        checkReleaseBuilds = false
        abortOnError = false
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}
