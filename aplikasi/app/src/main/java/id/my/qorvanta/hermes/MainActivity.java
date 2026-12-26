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
import android.media.AudioAttributes;
import android.media.RingtoneManager;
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
import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.Executors;
import java.util.concurrent.ScheduledExecutorService;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicInteger;
import org.json.JSONArray;
import org.json.JSONObject;

public class MainActivity extends Activity {

    private static final int FILE_CHOOSER_REQUEST_CODE = 1001;
    private static final int NOTIF_PERMISSION_REQUEST_CODE = 1002;
    private static final String CHANNEL_URGENT = "hermes_urgent_alerts_v2";
    private static final String CHANNEL_GENERAL = "hermes_general_alerts_v2";

    private WebView webView;
    private ValueCallback<Uri[]> filePathCallback;
    private final AtomicInteger notificationSequence = new AtomicInteger(100);
    private final AtomicBoolean isForeground = new AtomicBoolean(true);
    private ScheduledExecutorService backgroundPoller;
    private long lastPolledNotifId = 0L;
    private String lastAnnouncementUpdatedAt = "";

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

        startBackgroundNotificationPoller(appUrl);
    }

    @Override
    protected void onResume() {
        super.onResume();
        isForeground.set(true);
    }

    @Override
    protected void onPause() {
        super.onPause();
        isForeground.set(false);
    }

    @Override
    protected void onDestroy() {
        if (backgroundPoller != null) {
            backgroundPoller.shutdownNow();
        }
        super.onDestroy();
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String openPath = intent != null ? intent.getStringExtra("hermes_open_url") : null;
        if (openPath != null && !openPath.isEmpty() && webView != null) {
            webView.loadUrl(resolveUrl(getString(R.string.hermes_url), openPath));
        }
    }

    private void startBackgroundNotificationPoller(String appUrl) {
        backgroundPoller = Executors.newSingleThreadScheduledExecutor();
        backgroundPoller.scheduleWithFixedDelay(() -> {
            // While foregrounded, WebView JS handles polling cleanly without duplicate calls.
            if (isForeground.get()) {
                return;
            }
            try {
                android.content.SharedPreferences prefs = getSharedPreferences("hermes_notif_prefs", MODE_PRIVATE);
                if (lastPolledNotifId == 0L) {
                    lastPolledNotifId = prefs.getLong("last_notif_id", 0L);
                }
                if (lastAnnouncementUpdatedAt.isEmpty()) {
                    lastAnnouncementUpdatedAt = prefs.getString("last_ann_ts", "");
                }

                String pollEndpoint = resolveUrl(appUrl, "/notifications/poll?since_id=" + lastPolledNotifId);
                String cookies = CookieManager.getInstance().getCookie(appUrl);
                if (cookies == null || cookies.isEmpty()) {
                    return;
                }

                HttpURLConnection conn = (HttpURLConnection) new URL(pollEndpoint).openConnection();
                conn.setRequestMethod("GET");
                conn.setConnectTimeout(6000);
                conn.setReadTimeout(6000);
                conn.setRequestProperty("Accept", "application/json");
                conn.setRequestProperty("Cookie", cookies);

                if (conn.getResponseCode() != 200) {
                    conn.disconnect();
                    return;
                }

                BufferedReader reader = new BufferedReader(new InputStreamReader(conn.getInputStream()));
                StringBuilder sb = new StringBuilder();
                String line;
                while ((line = reader.readLine()) != null) {
                    sb.append(line);
                }
                reader.close();
                conn.disconnect();

                JSONObject json = new JSONObject(sb.toString());
                long latestId = json.optLong("latest_id", lastPolledNotifId);

                JSONArray pending = json.optJSONArray("pending");
                if (pending != null && pending.length() > 0) {
                    for (int i = 0; i < pending.length(); i++) {
                        JSONObject item = pending.optJSONObject(i);
                        if (item == null) continue;
                        long itemId = item.optLong("id", 0L);
                        if (itemId > 0L && itemId <= lastPolledNotifId) continue;
                        String title = item.optString("title", "Hermes Alert");
                        String body = item.optString("body", "");
                        String severity = item.optString("severity", "alert");
                        String actionUrl = item.optString("action_url", "/tasks");
                        runOnUiThread(() -> dispatchSystemNotification(title, body, severity, actionUrl));
                        if (itemId > latestId) {
                            latestId = itemId;
                        }
                    }
                }

                if (latestId > lastPolledNotifId) {
                    lastPolledNotifId = latestId;
                    prefs.edit().putLong("last_notif_id", lastPolledNotifId).apply();
                }

                JSONObject announcement = json.optJSONObject("announcement");
                if (announcement != null && announcement.optBoolean("enabled", false)) {
                    String updatedAt = announcement.optString("updated_at", "");
                    if (!updatedAt.isEmpty() && !updatedAt.equals(lastAnnouncementUpdatedAt)) {
                        lastAnnouncementUpdatedAt = updatedAt;
                        prefs.edit().putString("last_ann_ts", updatedAt).apply();
                        String title = announcement.optString("title", "Pengumuman Global Hermes");
                        String body = announcement.optString("message", "");
                        runOnUiThread(() -> dispatchSystemNotification(title, body, "urgent", "/dashboard"));
                    }
                }
            } catch (Exception ignored) {
            }
        }, 12, 15, TimeUnit.SECONDS);
    }

    private String resolveUrl(String baseUrl, String pathOrUrl) {
        if (pathOrUrl.startsWith("http://") || pathOrUrl.startsWith("https://")) {
            return pathOrUrl;
        }
        String normalizedBase = baseUrl.endsWith("/") ? baseUrl.substring(0, baseUrl.length() - 1) : baseUrl;
        String normalizedPath = pathOrUrl.startsWith("/") ? pathOrUrl : "/" + pathOrUrl;
        return normalizedBase + normalizedPath;
    }

    private boolean hasNotificationPermission() {
        if (Build.VERSION.SDK_INT >= 33) {
            return checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED;
        }
        return true;
    }

    private void requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= 33 && !hasNotificationPermission()) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, NOTIF_PERMISSION_REQUEST_CODE);
        }
    }

    private void createNotificationChannels() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            NotificationManager manager = getSystemService(NotificationManager.class);
            if (manager == null) return;

            Uri soundUri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION);
            AudioAttributes audioAttrs = new AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_NOTIFICATION)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                .build();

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
            urgent.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
            urgent.setSound(soundUri, audioAttrs);
            manager.createNotificationChannel(urgent);

            NotificationChannel general = new NotificationChannel(
                CHANNEL_GENERAL,
                "Hermes General Notifications",
                NotificationManager.IMPORTANCE_HIGH
            );
            general.setDescription("Agent updates and reminders.");
            general.enableVibration(true);
            general.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
            manager.createNotificationChannel(general);
        }
    }

    private void dispatchSystemNotification(String title, String body, String severity, String actionUrl) {
        if (!hasNotificationPermission()) {
            requestNotificationPermissionIfNeeded();
            return;
        }

        NotificationManager manager = getSystemService(NotificationManager.class);
        if (manager == null) return;

        boolean isUrgent = "urgent".equalsIgnoreCase(severity) || "alert".equalsIgnoreCase(severity);
        String channelId = isUrgent ? CHANNEL_URGENT : CHANNEL_GENERAL;
        int notifId = notificationSequence.incrementAndGet();

        Intent tapIntent = new Intent(this, MainActivity.class);
        tapIntent.setFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        tapIntent.putExtra("hermes_open_url", actionUrl != null ? actionUrl : "/tasks");

        int flags = PendingIntent.FLAG_UPDATE_CURRENT;
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            flags |= PendingIntent.FLAG_IMMUTABLE;
        }
        PendingIntent pendingIntent = PendingIntent.getActivity(this, notifId, tapIntent, flags);

        Notification.Builder builder = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O
            ? new Notification.Builder(this, channelId)
            : new Notification.Builder(this);

        builder.setSmallIcon(R.drawable.ic_stat_hermes)
            .setContentTitle(title != null && !title.isEmpty() ? title : "Hermes Agent")
            .setContentText(body != null ? body : "")
            .setStyle(new Notification.BigTextStyle().bigText(body != null ? body : ""))
            .setAutoCancel(true)
            .setContentIntent(pendingIntent);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            builder.setColor(Color.parseColor("#6366f1"));
            builder.setVisibility(Notification.VISIBILITY_PUBLIC);
            builder.setCategory(isUrgent ? Notification.CATEGORY_ALARM : Notification.CATEGORY_MESSAGE);
        }

        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            builder.setPriority(Notification.PRIORITY_HIGH);
            builder.setDefaults(Notification.DEFAULT_ALL);
        }

        manager.notify(notifId, builder.build());
    }

    public final class HermesAndroidBridge {
        @JavascriptInterface
        public boolean hasPermission() {
            return hasNotificationPermission();
        }

        @JavascriptInterface
        public void requestPermission() {
            runOnUiThread(() -> requestNotificationPermissionIfNeeded());
        }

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
