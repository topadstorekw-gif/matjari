import XCTest
final class KB: XCTestCase {
  let s = XCUIApplication(bundleIdentifier: "com.apple.mobilesafari")
  func mark(_ n: String) {
    let l = "\(Int(Date().timeIntervalSince1970 * 1000)) \(n)\n"; print("MARK", l)
    if let h = FileHandle(forWritingAtPath: "/tmp/marks.txt") { h.seekToEndOfFile(); h.write(l.data(using: .utf8)!); h.closeFile() }
  }
  func pause(_ t: Double) { Thread.sleep(forTimeInterval: t) }
  func shot(_ n: String) { try? XCUIScreen.main.screenshot().pngRepresentation.write(to: URL(fileURLWithPath: "/tmp/shots/\(n).png")) }
  // ضغطة على أول عنصر ظاهر بهذا الاسم
  @discardableResult func tap(_ n: String, _ q: XCUIElementQuery, _ label: String, _ wait: Double = 1.6, last: Bool = false) -> Bool {
    let all = q.matching(NSPredicate(format: "label CONTAINS %@ OR value CONTAINS %@ OR identifier CONTAINS %@", label, label, label)).allElementsBoundByIndex.filter { $0.exists && $0.frame.height > 5 && $0.frame.minY > 60 }
    guard let e = last ? all.last : all.first else { mark("MISSING \(n)"); shot("missing-\(n)"); return false }
    let f = e.frame; let c = s.coordinate(withNormalizedOffset: .zero).withOffset(CGVector(dx: f.midX, dy: f.midY))
    mark("\(n) @\(Int(f.midX)),\(Int(f.midY))"); c.tap(); pause(wait); shot(n); return true
  }
  func field(_ i: Int) -> XCUIElement { s.webViews.descendants(matching: .any).matching(NSPredicate(format: "elementType == %d OR elementType == %d", XCUIElement.ElementType.textField.rawValue, XCUIElement.ElementType.secureTextField.rawValue)).element(boundBy: i) }
  func done(_ n: String) {
    for l in ["Done", "Close", "تم", "إغلاق"] { let b = s.toolbars.buttons[l]; if b.exists && b.isHittable { mark(n); b.tap(); pause(1.8); shot(n); return } }
    for b in s.buttons.allElementsBoundByIndex where ["Done", "selected", "checkmark"].contains(b.label) && b.frame.minY > 300 { mark(n); b.tap(); pause(1.8); shot(n); return }
    mark("MISSING \(n)"); shot("missing-\(n)")
  }
  func run(_ port: Int, _ v: String) {
    XCUIDevice.shared.system.open(URL(string: "http://127.0.0.1:\(port)/")!); pause(6); shot("\(v)-0")
    if port == 8001 { try? s.debugDescription.write(toFile: "/tmp/shots/tree0.txt", atomically: true, encoding: .utf8) }
    let w = s.webViews
    guard tap("\(v)-01-open", w.descendants(matching: .link), "تسجيل الدخول", 2.5) || tap("\(v)-01-open", w.descendants(matching: .any), "حسابي", 2.5) else { return }
    if port == 8001 { try? s.debugDescription.write(toFile: "/tmp/shots/tree1.txt", atomically: true, encoding: .utf8) }
    tap("\(v)-02-pass", w.secureTextFields, "", 1.6); tapField("\(v)-03-email", 0)
    tap("\(v)-04-register", w.descendants(matching: .any), "إنشاء حساب", 2.2); tapField("\(v)-05-regphone", 1)
    tab("\(v)-06-login", "تسجيل الدخول"); tab("\(v)-07-register", "إنشاء حساب"); tab("\(v)-08-login", "تسجيل الدخول")
    done("\(v)-09-hide"); tapField("\(v)-10-show", 0); done("\(v)-11-hide"); tapField("\(v)-12-show", 0)
    drag("\(v)-13-drag-in", 0.35, 0.22); drag("\(v)-14-drag-out", 0.11, 0.2)
    tap("\(v)-15-forgot", w.descendants(matching: .link), "نسيت", 2.0); done("\(v)-16-hide"); tapField("\(v)-17-show", 0)
  }
  func tab(_ n: String, _ l: String) { tap(n, s.webViews.descendants(matching: .any).matching(NSPredicate(format: "elementType == %d OR elementType == %d OR elementType == %d", XCUIElement.ElementType.tab.rawValue, XCUIElement.ElementType.button.rawValue, XCUIElement.ElementType.radioButton.rawValue)), l, 2.0) }
  func tapField(_ n: String, _ i: Int) { let e = field(i); guard e.exists else { mark("MISSING \(n)"); shot("missing-\(n)"); return }; let f = e.frame; mark("\(n) @\(Int(f.midX)),\(Int(f.midY))"); s.coordinate(withNormalizedOffset: .zero).withOffset(CGVector(dx: f.midX, dy: f.midY)).tap(); pause(1.8); shot(n) }
  func drag(_ n: String, _ a: Double, _ b: Double) { mark(n); s.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: a)).press(forDuration: 0.05, thenDragTo: s.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: b))); pause(1.2); shot(n) }
  func testKB() {
    continueAfterFailure = true
    let ports = (try? String(contentsOfFile: "/tmp/ports.txt", encoding: .utf8)) ?? "8001 live"
    s.launch(); pause(5); shot("safari")
    for l in ["Continue", "Not Now", "Skip"] { let b = s.buttons[l]; if b.exists { b.tap(); pause(1) } }
    for line in ports.split(separator: "\n") { let p = line.split(separator: " "); run(Int(p[0])!, String(p[1])) }
    mark("END")
  }
}
