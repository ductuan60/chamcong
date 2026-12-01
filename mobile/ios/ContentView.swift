// Ứng dụng iOS bọc trang web chấm công GPS.
// Dùng: Xcode > New Project > iOS App (Interface: SwiftUI, Language: Swift),
// thay toàn bộ nội dung ContentView.swift bằng file này.
import SwiftUI
import WebKit
import CoreLocation

// ĐỔI thành địa chỉ web chấm công của công ty (bắt buộc https)
let SERVER_URL = URL(string: "https://congty.synology.me/chamcong/")!

struct ContentView: View {
    var body: some View {
        ChamCongWebView(url: SERVER_URL)
            .ignoresSafeArea(edges: .bottom)
    }
}

struct ChamCongWebView: UIViewRepresentable {
    let url: URL

    func makeCoordinator() -> Coordinator { Coordinator() }

    func makeUIView(context: Context) -> WKWebView {
        context.coordinator.location.requestWhenInUseAuthorization()

        let config = WKWebViewConfiguration()
        config.websiteDataStore = .default()          // giữ cookie đăng nhập
        config.applicationNameForUserAgent = "ChamCongApp/1.0"

        let web = WKWebView(frame: .zero, configuration: config)
        web.navigationDelegate = context.coordinator
        web.uiDelegate = context.coordinator
        web.allowsBackForwardNavigationGestures = true

        let refresh = UIRefreshControl()             // kéo xuống để tải lại
        refresh.addTarget(context.coordinator, action: #selector(Coordinator.reload), for: .valueChanged)
        web.scrollView.refreshControl = refresh

        context.coordinator.webView = web
        web.load(URLRequest(url: url))
        return web
    }

    func updateUIView(_ uiView: WKWebView, context: Context) {}

    final class Coordinator: NSObject, WKNavigationDelegate, WKUIDelegate {
        let location = CLLocationManager()
        weak var webView: WKWebView?

        @objc func reload() {
            webView?.reload()
            webView?.scrollView.refreshControl?.endRefreshing()
        }

        // Link ngoài (Google Maps...) mở bằng Safari/Maps
        func webView(_ webView: WKWebView, decidePolicyFor action: WKNavigationAction,
                     decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
            if let u = action.request.url, let host = u.host,
               host.caseInsensitiveCompare(SERVER_URL.host ?? "") != .orderedSame,
               action.navigationType == .linkActivated {
                UIApplication.shared.open(u)
                decisionHandler(.cancel)
                return
            }
            decisionHandler(.allow)
        }

        // Mở link target=_blank ngay trong app
        func webView(_ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration,
                     for action: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
            if let u = action.request.url { UIApplication.shared.open(u) }
            return nil
        }

        func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
            let html = """
            <meta name='viewport' content='width=device-width,initial-scale=1'>
            <div style='font-family:-apple-system;padding:60px 20px;text-align:center'>
            <h2>Không kết nối được máy chủ</h2><p>Kiểm tra Wi-Fi/4G rồi kéo xuống để tải lại.</p></div>
            """
            webView.loadHTMLString(html, baseURL: nil)
        }

        // Hộp thoại alert()/confirm() của trang web (vd. xác nhận xoá)
        private func present(_ alert: UIAlertController) {
            let scene = UIApplication.shared.connectedScenes.first as? UIWindowScene
            var top = scene?.windows.first(where: { $0.isKeyWindow })?.rootViewController
            while let p = top?.presentedViewController { top = p }
            top?.present(alert, animated: true)
        }

        func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String,
                     initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
            let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
            a.addAction(UIAlertAction(title: "OK", style: .default) { _ in completionHandler() })
            present(a)
        }

        func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String,
                     initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
            let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
            a.addAction(UIAlertAction(title: "Huỷ", style: .cancel) { _ in completionHandler(false) })
            a.addAction(UIAlertAction(title: "Đồng ý", style: .destructive) { _ in completionHandler(true) })
            present(a)
        }
    }
}
