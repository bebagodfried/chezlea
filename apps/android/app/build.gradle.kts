plugins { id("com.android.application") }
android {
    namespace = "com.chezlea.mobile"
    compileSdk = 37
    defaultConfig {
        applicationId = "com.chezlea.mobile"
        minSdk = 28
        targetSdk = 37
        versionCode = 4
        versionName = "0.3.0"
    }
    buildFeatures { buildConfig = true }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    buildTypes { release { isMinifyEnabled = false } }
}
dependencies { testImplementation("junit:junit:4.13.2") }
