# Keep WebView JavaScript interfaces and MainActivity intact
-keepattributes *Annotation*
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}
