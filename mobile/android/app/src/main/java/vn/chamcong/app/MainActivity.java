package vn.chamcong.app;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Bundle;
import android.os.Environment;
import android.text.InputType;
import android.view.Menu;
import android.view.MenuItem;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.URLUtil;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.EditText;
import android.widget.Toast;

/** Ứng dụng bọc trang web chấm công GPS trên NAS. */
public class MainActivity extends Activity {

    private static final int REQ_LOCATION = 1;
    private static final String PREF_URL = "server_url";

    private WebView web;
    private SharedPreferences prefs;
    private GeolocationPermissions.Callback pendingGeoCallback;
    private String pendingGeoOrigin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        prefs = getSharedPreferences("config", MODE_PRIVATE);

        web = new WebView(this);
        setContentView(web);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setGeolocationEnabled(true);
        s.setUserAgentString(s.getUserAgentString() + " ChamCongApp/1.0");

        CookieManager.getInstance().setAcceptCookie(true);

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri target = request.getUrl();
                String serverHost = Uri.parse(serverUrl()).getHost();
                if (serverHost != null && serverHost.equalsIgnoreCase(target.getHost())) {
                    return false; // trang của hệ thống chấm công: mở trong app
                }
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, target)); // Google Maps, link ngoài
                } catch (ActivityNotFoundException ignored) { }
                return true;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    showErrorPage(String.valueOf(error.getDescription()));
                }
            }
        });

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback callback) {
                if (hasLocationPermission()) {
                    callback.invoke(origin, true, false);
                } else {
                    pendingGeoOrigin = origin;
                    pendingGeoCallback = callback;
                    requestPermissions(new String[]{
                            Manifest.permission.ACCESS_FINE_LOCATION,
                            Manifest.permission.ACCESS_COARSE_LOCATION}, REQ_LOCATION);
                }
            }
        });

        // Tải file Excel (CSV) từ trang quản trị, giữ nguyên phiên đăng nhập
        web.setDownloadListener((url, userAgent, contentDisposition, mimeType, length) -> {
            try {
                DownloadManager.Request req = new DownloadManager.Request(Uri.parse(url));
                req.addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url));
                req.addRequestHeader("User-Agent", userAgent);
                String name = URLUtil.guessFileName(url, contentDisposition, mimeType);
                req.setTitle(name);
                req.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
                req.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
                ((DownloadManager) getSystemService(DOWNLOAD_SERVICE)).enqueue(req);
                Toast.makeText(this, "Đang tải " + name + " vào thư mục Download", Toast.LENGTH_LONG).show();
            } catch (Exception e) {
                Toast.makeText(this, "Không tải được file, hãy tải trên máy tính.", Toast.LENGTH_LONG).show();
            }
        });

        if (!hasLocationPermission()) {
            requestPermissions(new String[]{
                    Manifest.permission.ACCESS_FINE_LOCATION,
                    Manifest.permission.ACCESS_COARSE_LOCATION}, REQ_LOCATION);
        }

        if (savedInstanceState != null) {
            web.restoreState(savedInstanceState);
        } else if (!isValidUrl(serverUrl())) {
            askServerUrl(true);
        } else {
            web.loadUrl(serverUrl());
        }
    }

    private boolean hasLocationPermission() {
        return checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
                || checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode != REQ_LOCATION) return;
        boolean granted = false;
        for (int r : grantResults) granted |= (r == PackageManager.PERMISSION_GRANTED);
        if (pendingGeoCallback != null) {
            pendingGeoCallback.invoke(pendingGeoOrigin, granted, false);
            pendingGeoCallback = null;
        }
        if (!granted) {
            Toast.makeText(this, "Cần cấp quyền Vị trí để chấm công. Vào Cài đặt > Ứng dụng > Chấm công > Quyền.",
                    Toast.LENGTH_LONG).show();
        } else {
            web.reload();
        }
    }

    private String serverUrl() {
        return prefs.getString(PREF_URL, getString(R.string.default_server_url)).trim();
    }

    private static boolean isValidUrl(String u) {
        Uri p = Uri.parse(u);
        return ("https".equals(p.getScheme()) || "http".equals(p.getScheme()))
                && p.getHost() != null && !p.getHost().isEmpty();
    }

    private void askServerUrl(boolean firstTime) {
        EditText input = new EditText(this);
        input.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        input.setText(serverUrl());
        input.setSelection(input.getText().length());
        input.setHint("https://congty.synology.me/chamcong/");

        AlertDialog.Builder b = new AlertDialog.Builder(this)
                .setTitle("Địa chỉ máy chủ chấm công")
                .setView(input)
                .setCancelable(!firstTime)
                .setPositiveButton("Lưu", (d, w) -> {
                    String u = input.getText().toString().trim();
                    if (!u.startsWith("http://") && !u.startsWith("https://")) u = "https://" + u;
                    if (!isValidUrl(u)) {
                        Toast.makeText(this, "Địa chỉ không hợp lệ", Toast.LENGTH_SHORT).show();
                        askServerUrl(firstTime);
                        return;
                    }
                    prefs.edit().putString(PREF_URL, u).apply();
                    web.loadUrl(u);
                });
        if (!firstTime) b.setNegativeButton("Huỷ", null);
        b.show();
    }

    private void showErrorPage(String detail) {
        String html = "<meta name='viewport' content='width=device-width,initial-scale=1'>"
                + "<div style='font-family:sans-serif;padding:40px 20px;text-align:center'>"
                + "<h2>Không kết nối được máy chủ</h2>"
                + "<p>Kiểm tra Wi-Fi/4G, hoặc địa chỉ máy chủ trong menu ⋮ &gt; Đổi địa chỉ máy chủ.</p>"
                + "<p style='color:#888;font-size:13px'>" + android.text.TextUtils.htmlEncode(detail) + "</p>"
                + "<p>Nhấn menu ⋮ &gt; Tải lại để thử lại.</p></div>";
        web.loadDataWithBaseURL(null, html, "text/html", "utf-8", null);
    }

    @Override
    public boolean onCreateOptionsMenu(Menu menu) {
        menu.add(0, 1, 0, "Tải lại");
        menu.add(0, 2, 1, "Đổi địa chỉ máy chủ");
        return true;
    }

    @Override
    public boolean onOptionsItemSelected(MenuItem item) {
        if (item.getItemId() == 1) {
            if (isValidUrl(serverUrl())) web.loadUrl(serverUrl());
            return true;
        }
        if (item.getItemId() == 2) {
            askServerUrl(false);
            return true;
        }
        return super.onOptionsItemSelected(item);
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        web.saveState(outState);
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush(); // giữ đăng nhập sau khi tắt app
    }
}
