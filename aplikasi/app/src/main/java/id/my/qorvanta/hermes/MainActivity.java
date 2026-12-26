package id.my.qorvanta.hermes;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.KeyEvent;
import android.view.Window;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import java.util.concurrent.atomic.AtomicInteger;

public class MainActivity extends Activity {

    private static final int FILE_CHOOSER_REQUEST_CODE = 1001;
    private static final int NOTIF_PERMISSION_REQUEST_CODE = 1002;
    private static final String CHANNEL_URGENT = "hermes_urgent_alerts";
    private static final String CHANNEL_GENERAL = "hermes_general_alerts";

    private WebView webView;
    private ValueCallback<Uri[]> filePathCallback;
    private final AtomicInteger notificationSequence = new AtomicInteger(100);

    @SuppressLint("SetJavaScriptEnabled")
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        Window window = getWindow();
        window.setStatusBarColor(Color.parseColor("#07080d"));
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            window.setNavigationBarColor(Color.parseColor("#07080d"));
        }

        createNotificationChannels();
        requestNotificationPermissionIfNeeded();

        webView = new WebView(this);
        webView.setBackgroundColor(Color.parseColor("#07080d"));
        setContentView(webView);

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        // Keep DOM/localStorage enabled for client-side API Keys and JWT House Key auto-login.
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setAllowFileAccess(true);
        settings.setAllowContentAccess(true);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);
        settings.setCacheMode(WebSettings.LOAD_DEFAULT);

        CookieManager.getInstance().setAcceptCookie(true);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            CookieManager.getInstance().setAcceptThirdPartyCookies(webView, true);
        }

        webView.addJavascriptInterface(new HermesAndroidBridge(), "HermesAndroidBridge");

        final String appUrl = getString(R.string.hermes_url);
        final String allowedHost = Uri.parse(appUrl).getHost();

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri uri = request.getUrl();
                String host = uri.getHost();
                if (host != null && allowedHost != null && host.endsWith(allowedHost)) {
                    return false;
                }
                startActivity(new Intent(Intent.ACTION_VIEW, uri));
                return true;
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (filePathCallback != null) {
                    filePathCallback.onReceiveValue(null);
                }
                filePathCallback = callback;
                try {
                    startActivityForResult(params.createIntent(), FILE_CHOOSER_REQUEST_CODE);
                } catch (Exception e) {
                    filePathCallback = null;
                    return false;
                }
                return true;
            }
        });

        String openPath = getIntent() != null ? getIntent().getStringExtra("hermes_open_url") : null;
        if (openPath != null && !openPath.isEmpty()) {
            webView.loadUrl(resolveUrl(appUrl, openPath));
        } else if (savedInstanceState != null) {
            webView.restoreState(savedInstanceState);
        } else {
            webView.loadUrl(appUrl);
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String openPath = intent != null ? intent.getStringExtra("hermes_open_url") : null;
        if (openPath != null && !openPath.isEmpty() && webView != null) {
            webView.loadUrl(resolveUrl(getString(R.string.hermes_url), openPath));
        }
    }

    private String resolveUrl(String baseUrl, String pathOrUrl) {
        if (pathOrUrl.startsWith("http://") || pathOrUrl.startsWith("https://")) {
            return pathOrUrl;
        }
        String normalizedBase = baseUrl.endsWith("/") ? baseUrl.substring(0, baseUrl.length() - 1) : baseUrl;
        String normalizedPath = pathOrUrl.startsWith("/") ? pathOrUrl : "/" + pathOrUrl;
        return normalizedBase + normalizedPath;
    }

    private void requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= 33) {
            if (checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, NOTIF_PERMISSION_REQUEST_CODE);
            }
        }
    }

    private void createNotificationChannels() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            NotificationManager manager = getSystemService(NotificationManager.class);
            if (manager == null) return;

            NotificationChannel urgent = new NotificationChannel(
                CHANNEL_URGENT,
                "Hermes Priority & Emergency Alerts",
                NotificationManager.IMPORTANCE_HIGH
            );
            urgent.setDescription("High-priority agent reminders, schedules, and global alerts.");
            urgent.enableVibration(true);
            urgent.setVibrationPattern(new long[]{0, 300, 150, 300});
            urgent.enableLights(true);
            urgent.setLightColor(Color.parseColor("#6366f1"));
            manager.createNotificationChannel(urgent);

            NotificationChannel general = new NotificationChannel(
                CHANNEL_GENERAL,
                "Hermes General Notifications",
                NotificationManager.IMPORTANCE_DEFAULT
            );
            general.setDescription("Standard agent updates and summaries.");
            manager.createNotificationChannel(general);
        }
    }

    private void dispatchSystemNotification(String title, String body, String severity, String actionUrl) {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            return;
        }

        NotificationManager manager = getSystemService(NotificationManager.class);
        if (manager == null) return;

        boolean isUrgent = "urgent".equalsIgnoreCase(severity) || "alert".equalsIgnoreCase(severity);
        String channelId = isUrgent ? CHANNEL_URGENT : CHANNEL_GENERAL;

        Intent tapIntent = new Intent(this, MainActivity.class);
        tapIntent.setFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        tapIntent.putExtra("hermes_open_url", actionUrl != null ? actionUrl : "/tasks");

        int flags = PendingIntent.FLAG_UPDATE_CURRENT;
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            flags |= PendingIntent.FLAG_IMMUTABLE;
        }
        PendingIntent pendingIntent = PendingIntent.getActivity(this, notificationSequence.get(), tapIntent, flags);

        Notification.Builder builder = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O
            ? new Notification.Builder(this, channelId)
            : new Notification.Builder(this);

        builder.setSmallIcon(R.drawable.ic_launcher)
            .setContentTitle(title != null && !title.isEmpty() ? title : "Hermes Agent")
            .setContentText(body != null ? body : "")
            .setStyle(new Notification.BigTextStyle().bigText(body != null ? body : ""))
            .setAutoCancel(true)
            .setContentIntent(pendingIntent);

        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            builder.setPriority(isUrgent ? Notification.PRIORITY_HIGH : Notification.PRIORITY_DEFAULT);
        }

        manager.notify(notificationSequence.incrementAndGet(), builder.build());
    }

    public final class HermesAndroidBridge {
        @JavascriptInterface
        public void notify(String title, String body, String severity, String actionUrl) {
            runOnUiThread(() -> dispatchSystemNotification(title, body, severity, actionUrl));
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        if (requestCode == FILE_CHOOSER_REQUEST_CODE && filePathCallback != null) {
            Uri[] results = WebChromeClient.FileChooserParams.parseResult(resultCode, data);
            filePathCallback.onReceiveValue(results);
            filePathCallback = null;
            return;
        }
        super.onActivityResult(requestCode, resultCode, data);
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        webView.saveState(outState);
    }

    @Override
    public boolean onKeyDown(int keyCode, KeyEvent event) {
        if (keyCode == KeyEvent.KEYCODE_BACK && webView.canGoBack()) {
            webView.goBack();
            return true;
        }
        return super.onKeyDown(keyCode, event);
    }
}
