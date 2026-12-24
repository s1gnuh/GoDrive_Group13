/* ================== GoDrive - trang khách ================== */

const LANG_KEY = "godrive_lang";
const THEME_KEY = "godrive_theme";
const CONTACT_KEY = "godrive_contact";
const AUTH_TOKEN_KEY = "godrive_customer_token";
const AUTH_USER_KEY = "godrive_customer";

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

function store(key, value) {
    try {
        if (value === undefined) return localStorage.getItem(key);
        if (value === null) localStorage.removeItem(key);
        else localStorage.setItem(key, value);
    } catch (_) { return null; }
}

// Escape dữ liệu trước khi chèn vào innerHTML để chống XSS
function esc(value) {
    return String(value ?? "").replace(/[&<>"']/g, ch => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" }[ch]));
}

// Chỉ cho phép ảnh http(s)
function safeUrl(value) {
    const url = String(value ?? "").trim();
    return /^https?:\/\//i.test(url) ? url : "";
}

const icon = (name, cls = "") => `<svg class="i ${cls}"><use href="#i-${name}"/></svg>`;

/* ================== Đa ngôn ngữ ================== */

// Bản dịch tiếng Anh cho nội dung tĩnh trong index.html (tiếng Việt lấy từ chính HTML)
const EN_STATIC = {
    "skip": "Skip to car list",
    "nav.aria": "Main navigation",
    "nav.home": "Home",
    "nav.cars": "Find a car",
    "nav.how": "How it works",
    "nav.about": "Why GoDrive",
    "nav.faq": "FAQ",
    "nav.lookup": "My bookings",
    "nav.book": "Book now",
    "nav.menu": "Open menu",
    "auth.aria": "Sign in or sign up",
    "account.aria": "My account",
    "lang.switch": "Chuyển sang tiếng Việt",
    "theme.toggle": "Toggle light/dark mode",
    "hero.pill": "Book in 30 seconds · Track it anytime",
    "hero.title": "Explore every journey<br><span class=\"gradient-text\">your way</span>",
    "hero.desc": "Pick the right car, preview the total cost and book instantly. Fast confirmation, transparent pricing, no hidden fees.",
    "hero.cta": "Find a car",
    "hero.how": "How it works",
    "hero.statCars": "cars available",
    "hero.statCities": "cities",
    "hero.statSupport": "support",
    "hero.float1": "Booking confirmed",
    "hero.float1s": "We'll contact you shortly",
    "hero.float2s": "Average rating",
    "search.location": "Pick-up location",
    "search.allLocations": "All locations",
    "city.hn": "Hanoi",
    "city.hcm": "Ho Chi Minh City",
    "city.dn": "Da Nang",
    "search.start": "Pick-up date",
    "search.end": "Return date",
    "search.btn": "Search",
    "cars.eyebrow": "Our fleet",
    "cars.title": "Choose the right car",
    "cars.filterAria": "Filter by car type",
    "cars.brand": "Brand",
    "cars.brandAria": "Filter by brand",
    "cars.all": "All",
    "cars.sort": "Sort",
    "cars.sortFeatured": "Most popular",
    "cars.sortLow": "Price: low to high",
    "cars.sortHigh": "Price: high to low",
    "cars.emptyTitle": "No matching cars",
    "cars.emptyDesc": "Try another location or remove some filters.",
    "cars.reset": "Clear filters",
    "how.eyebrow": "3 simple steps",
    "how.title": "Renting a car has never been <span class=\"gradient-text\">this easy</span>",
    "how.s1": "Choose a car & dates",
    "how.s1d": "Filter by type and location, and see the daily price right away.",
    "how.s2": "Sign in & confirm",
    "how.s2d": "Sign up with your email in 30 seconds, no email confirmation needed. Your details are pre-filled and the total is calculated for you.",
    "how.s3": "Get confirmed & hit the road",
    "how.s3d": "GoDrive contacts you to confirm. Track your booking status anytime.",
    "why.eyebrow": "Why GoDrive?",
    "why.title": "A <span class=\"gradient-text\">different</span> car rental experience",
    "why.f1": "Membership tiers",
    "why.f1d": "The more you rent, the higher you climb: Bronze, Silver, Gold, Platinum, Diamond.",
    "why.f2": "Transparent pricing",
    "why.f2d": "No hidden fees. Know exactly what you pay before confirming.",
    "why.f3": "No double bookings",
    "why.f3d": "Our system checks every car's schedule so your car is always ready.",
    "why.f4": "Caring support",
    "why.f4d": "The GoDrive team is here for you 24/7 throughout your trip.",
    "faq.eyebrow": "FAQ",
    "faq.title": "Frequently asked questions",
    "faq.desc": "Can't find an answer? Call <a href=\"tel:0365551920\">0365 551 920</a> for help.",
    "faq.q1": "Do I need an account to book a car?",
    "faq.a1": "Yes. Sign up with an email and password - no email confirmation needed, so it works right away. Your bookings are saved and you earn membership tiers.",
    "faq.q2": "When will my booking be confirmed?",
    "faq.a2": "New bookings are \"Pending\". A GoDrive staff member will call the phone number you entered to confirm.",
    "faq.q3": "How can I view my booking?",
    "faq.a3": "Sign in and click your name in the menu to see every booking, its payment status and your membership tier. Forgot your password? Call 0365 551 920 to get a new one.",
    "faq.q4": "How is the price calculated?",
    "faq.a4": "Total = daily rate × number of rental days. The amount is shown clearly before you confirm.",
    "cta.eyebrow": "Ready to go?",
    "cta.title": "Start your journey today",
    "cta.desc": "Brand-new cars are waiting for you in Hanoi, Ho Chi Minh City and Da Nang.",
    "footer.about": "A fast, transparent self-drive car rental platform. With you on every journey.",
    "footer.explore": "Explore",
    "footer.aboutUs": "About us",
    "footer.support": "Support",
    "footer.admin": "Admin portal",
    "footer.contact": "Contact",
    "footer.support247": "24/7 support",
    "footer.copy": "© 2026 GoDrive · A non-commercial learning project, not a real car rental service.",
    "footer.disclaimer": "Disclaimer",
    "demo.text": "A non-commercial learning project, not a real car rental service. No real bookings or payments.",
    "demo.more": "Read the disclaimer",
    "demo.short": "A learning project, not a real service.",
    "demo.moreShort": "Details",
    "backTop": "Back to top",
    "close": "Close",
    "booking.aria": "Book a car",
    "form.phone": "Phone number",
    "help.open": "How to use",
    "help.footer": "User guide",
    "refresh.link": "Load the latest version",
    "hero.fromPrice": "Prices from",
    "brands.title": "Car brands available at GoDrive",
    "cities.eyebrow": "Pick-up points",
    "cities.title": "Available in <span class=\"gradient-text\">major cities</span>",
    "cities.sub": "Choose a city to see the cars ready there right now."
};

// Chuỗi dùng trong JS: [tiếng Việt, tiếng Anh]
const STR = {
    pageTitle: ["GoDrive - Thuê xe tự lái dễ dàng", "GoDrive - Easy self-drive car rental"],
    metaDesc: ["GoDrive - thuê xe tự lái nhanh chóng, giá minh bạch, có hạng thành viên. Có xe tại Hà Nội, TP. Hồ Chí Minh và Đà Nẵng.", "GoDrive - fast self-drive car rental with transparent pricing and membership tiers. Available in Hanoi, Ho Chi Minh City and Da Nang."],
    loadingCars: ["Đang tải danh sách xe...", "Loading cars..."],
    loadFail: ["Không tải được danh sách xe. Vui lòng thử lại.", "Couldn't load cars. Please try again."],
    allBrands: ["Tất cả hãng", "All brands"],
    tier_diamond: ["Kim cương", "Diamond"],
    tier_platinum: ["Bạch kim", "Platinum"],
    tier_gold: ["Vàng", "Gold"],
    tier_silver: ["Bạc", "Silver"],
    tier_bronze: ["Đồng", "Bronze"],
    tierOver: ["Trên", "Over"],
    tierFrom: ["Từ", "From"],
    tierFrom0: ["Mới tham gia", "Starting tier"],
    tierTop: ["Bạn đang ở hạng cao nhất. Cảm ơn bạn đã đồng hành cùng GoDrive!", "You're at the highest tier. Thank you for riding with GoDrive!"],
    tierNeed: ["Thuê thêm {amount} để lên hạng {tier}", "Rent {amount} more to reach {tier}"],
    memberHello: ["Hạng thành viên của", "Membership of"],
    memberSpent: ["Đã thuê", "Total rented"],
    memberRank: ["Xếp hạng", "Ranking"],
    memberBookings: ["Số đơn", "Bookings"],
    memberNote: ["Số tiền chỉ tính các đơn đã được GoDrive xác nhận.", "Only bookings confirmed by GoDrive are counted."],
    carCount: ["Hiển thị {n} xe · {a} xe sẵn sàng", "Showing {n} cars · {a} available"],
    days: ["{n} ngày", "{n} day(s)"],
    hint: ["Thuê <strong>{n} ngày</strong> · Bạn có thể đổi ngày khi đặt xe", "Renting for <strong>{n} day(s)</strong> · You can change dates when booking"],
    featured: ["Được yêu thích", "Popular"],
    seats: ["{n} chỗ", "{n} seats"],
    auto: ["Tự động", "Automatic"],
    perDay: ["/ngày", "/day"],
    book: ["Đặt xe", "Book"],
    unavailable: ["Kín lịch ngày này", "Booked for these dates"],
    rented: ["Đang cho thuê", "Rented"],
    notAvailableToast: ["Xe đã kín lịch trong những ngày bạn chọn. Hãy đổi ngày ở ô tìm xe.", "This car is booked for the dates you chose. Try other dates in the search box."],
    fullyBooked: ["Kín lịch", "Booked"],
    cancelBooking: ["Hủy đơn", "Cancel booking"],
    cancelBookingSure: ["Bấm lần nữa để hủy đơn", "Click again to cancel"],
    cancelBookingDone: ["Đã hủy đơn", "Booking cancelled"],
    sessionExpired: ["Phiên đăng nhập đã hết hạn, vui lòng đăng nhập lại", "Your session has expired, please sign in again"],
    contactInfo: ["Thông tin liên hệ", "Contact information"],
    tripInfo: ["Chuyến đi", "Trip details"],
    fullName: ["Họ và tên", "Full name"],
    phone: ["Số điện thoại", "Phone number"],
    namePh: ["Nguyễn Văn A", "John Smith"],
    pickupDate: ["Ngày nhận xe", "Pick-up date"],
    returnDate: ["Ngày trả xe", "Return date"],
    dailyRate: ["Giá thuê / ngày", "Daily rate"],
    rentalDays: ["Số ngày thuê", "Rental days"],
    total: ["Tổng cộng", "Total"],
    confirmBooking: ["Xác nhận đặt xe", "Confirm booking"],
    bookingNote: ["Bạn chưa phải thanh toán ngay. GoDrive sẽ gọi điện xác nhận đơn.", "No payment now. GoDrive will call you to confirm the booking."],
    demoNote: ["Bản demo học tập: đơn đặt xe không có giá trị và không phát sinh thanh toán. Vui lòng dùng thông tin giả.", "Learning demo: bookings have no value and no payment is taken. Please use made-up details."],
    demoMore: ["Xem tuyên bố miễn trừ", "Read the disclaimer"],
    discTitle: ["Trước khi bạn tiếp tục", "Before you continue"],
    discSub: ["GoDrive là dự án học tập, vui lòng đọc kỹ các lưu ý sau", "GoDrive is a learning project, please read the notes below"],
    disc1: ["<b>Dự án học tập, phi thương mại.</b> Đây không phải doanh nghiệp và không cung cấp dịch vụ cho thuê xe thật.", "<b>Non-commercial learning project.</b> This is not a business and does not provide a real car rental service."],
    disc2: ["<b>Không nhận thanh toán.</b> Đơn đặt xe chỉ để thử nghiệm, không có giá trị và không có xe nào được giao.", "<b>No payments are accepted.</b> Bookings are for testing only, have no value and no car is delivered."],
    disc3: ["<b>Không nhập thông tin cá nhân thật</b> (họ tên, số điện thoại, email, địa chỉ). Dữ liệu demo có thể bị xóa bất cứ lúc nào.", "<b>Do not enter real personal information</b> (name, phone, email, address). Demo data may be deleted at any time."],
    disc4: ["Xe, giá, đánh giá và số liệu là <b>dữ liệu mẫu</b>. Tên các hãng xe chỉ dùng để minh họa.", "Cars, prices, ratings and figures are <b>sample data</b>. Car brand names are used for illustration only."],
    discAgree: ["Tôi hiểu đây là dự án học tập, không phải dịch vụ thật", "I understand this is a learning project, not a real service"],
    discOk: ["Đã hiểu, vào trang", "I understand, continue"],
    discLang: ["English", "Tiếng Việt"],
    errName: ["Vui lòng nhập họ tên", "Please enter your name"],
    errNameShort: ["Họ tên phải có ít nhất 2 chữ cái", "Your name needs at least 2 letters"],
    errNameChars: ["Họ tên chỉ được chứa chữ cái", "Name can only contain letters"],
    errPhone: ["Số điện thoại phải gồm 10 số, bắt đầu bằng 03, 05, 07, 08 hoặc 09", "Enter a 10-digit mobile number starting with 03, 05, 07, 08 or 09"],
    errPhoneEmpty: ["Vui lòng nhập số điện thoại", "Please enter your phone number"],
    errPhoneChars: ["Số điện thoại chỉ được nhập số, tối đa 10 số", "Phone number: digits only, max 10"],
    errEmail: ["Email chưa đúng, ví dụ đúng: ten@gmail.com", "Invalid email, for example: name@gmail.com"],
    errEmailEmpty: ["Vui lòng nhập email", "Please enter your email"],
    errDateEmpty: ["Vui lòng chọn ngày", "Please choose a date"],
    errTooFar: ["Chỉ nhận đặt xe trước tối đa 1 năm", "Bookings can be made up to 1 year ahead"],
    errTooLong: ["Thời gian thuê tối đa 90 ngày", "The maximum rental period is 90 days"],
    errPasswordEmpty: ["Vui lòng nhập mật khẩu", "Please enter your password"],
    errPasswordLong: ["Mật khẩu tối đa 72 ký tự", "Password can have at most 72 characters"],
    errPasswordBlank: ["Mật khẩu không được chỉ gồm khoảng trắng", "Password cannot be only spaces"],
    errAddrDetailChars: ["Hãy ghi số nhà hoặc tên tòa nhà", "Please include a house number or building name"],
    errDates: ["Ngày trả xe phải sau ngày nhận xe", "Return date must be after pick-up date"],
    errPast: ["Ngày nhận xe không được ở quá khứ", "Pick-up date cannot be in the past"],
    successTitle: ["Đặt xe thành công!", "Booking successful!"],
    successDesc: ["Mã đơn của bạn là <strong>#{id}</strong>. GoDrive sẽ liên hệ qua số {phone} để xác nhận.", "Your booking code is <strong>#{id}</strong>. GoDrive will call {phone} to confirm."],
    car: ["Xe", "Car"],
    dates: ["Thời gian", "Dates"],
    trackBooking: ["Đơn của tôi", "My bookings"],
    done: ["Xong", "Done"],
    bookedToast: ["Đặt xe thành công! Mã đơn #{id}", "Booking successful! Code #{id}"],
    lookupFound: ["Tìm thấy {n} đơn", "Found {n} booking(s)"],
    needLogin: ["Vui lòng đăng nhập để đặt xe", "Please sign in to book a car"],
    errorPrefix: ["Lỗi: ", "Error: "],
    pending: ["Chờ xác nhận", "Pending"],
    confirmed: ["Đã xác nhận", "Confirmed"],
    cancelled: ["Đã hủy", "Cancelled"],
    datesInvalidToast: ["Ngày trả xe phải sau ngày nhận xe", "Return date must be after pick-up date"],
    themeDark: ["Đã bật chế độ tối", "Dark mode on"],
    themeLight: ["Đã bật chế độ sáng", "Light mode on"],
    openMenu: ["Mở menu", "Open menu"],
    closeMenu: ["Đóng menu", "Close menu"],
    network: ["Không kết nối được máy chủ. Vui lòng thử lại.", "Couldn't reach the server. Please try again."],
    helpTitle: ["Hướng dẫn đặt xe", "How to book a car"],
    helpSub: ["4 bước đơn giản từ đăng ký đến nhận xe", "4 simple steps from sign-up to pick-up"],
    h1t: ["Tìm xe phù hợp", "Find the right car"],
    h1d: ["Chọn địa điểm và ngày thuê, sau đó lọc theo loại xe hoặc hãng xe.", "Choose a location and dates, then filter by car type or brand."],
    h2t: ["Đặt xe trong 30 giây", "Book in 30 seconds"],
    h2d: ["Bấm \"Đặt xe\", đăng nhập hoặc đăng ký bằng email (không cần xác nhận mail). Họ tên và số điện thoại được điền sẵn, bạn chỉ cần kiểm tra tổng tiền rồi xác nhận.", "Click \"Book\", then sign in or sign up with your email (no email confirmation needed). Your name and phone are pre-filled - just check the total and confirm."],
    h3t: ["Chờ GoDrive xác nhận", "Wait for confirmation"],
    h3d: ["Nhân viên sẽ gọi điện xác nhận đơn. Bạn chưa phải thanh toán khi đặt.", "Our staff will call you to confirm. No payment is needed when booking."],
    h4t: ["Xem lại đơn bất cứ lúc nào", "Review your bookings anytime"],
    h4d: ["Bấm tên bạn trên thanh menu để xem lại toàn bộ đơn, tình trạng thanh toán và hạng thành viên.", "Click your name in the menu to review every booking, its payment status and your membership tier."],
    tipLang: ["Nút 🌐 đổi ngôn ngữ Việt/Anh, nút ☀/🌙 đổi giao diện sáng/tối.", "Use 🌐 to switch Vietnamese/English and ☀/🌙 for light/dark mode."],
    tipRefresh: ["Trang hiển thị lạ sau khi website cập nhật?", "Page looks odd after a website update?"],
    tipHotline: ["Cần hỗ trợ? Gọi", "Need help? Call"],
    refreshNow: ["Tải lại bản mới nhất", "Load the latest version"],
    refreshing: ["Đang tải bản mới nhất...", "Loading the latest version..."],
    gotIt: ["Đã hiểu", "Got it"],
    findCarNow: ["Tìm xe ngay", "Find a car"],
    versionLabel: ["Phiên bản", "Version"],
    quickView: ["Xem chi tiết", "View details"],
    estLine: ["{n} ngày · {total}", "{n} day(s) · {total}"],
    brandCars: ["{n} xe", "{n} cars"],
    cityCars: ["{n} xe sẵn sàng", "{n} cars ready"],
    cityFrom: ["Giá từ {price}/ngày", "From {price}/day"],
    cityNone: ["Tạm hết xe", "Fully booked"],
    cityView: ["Xem xe", "See cars"],
    specSeats: ["Số chỗ", "Seats"],
    specType: ["Dáng xe", "Body type"],
    specGear: ["Hộp số", "Transmission"],
    specLocation: ["Nhận xe tại", "Pick-up at"],
    includedTitle: ["Quyền lợi khi thuê tại GoDrive", "What you get with GoDrive"],
    inc1: ["Tích hạng thành viên theo tổng tiền đã thuê", "Earn membership tiers as you rent more"],
    inc2: ["Giá minh bạch, tổng tiền hiển thị trước khi xác nhận", "Transparent pricing, total shown before you confirm"],
    inc3: ["Hệ thống tự kiểm tra lịch, không lo trùng đơn", "Automatic schedule check, no double bookings"],
    inc4: ["Hỗ trợ 24/7 qua hotline 0365 551 920", "24/7 support via hotline 0365 551 920"],
    estTotal: ["Tạm tính {n} ngày", "Estimate for {n} day(s)"],
    bookThis: ["Đặt xe này", "Book this car"],
    similar: ["Xe tương tự", "Similar cars"],
    payLabel: ["Thanh toán", "Payment"],
    payMethodTbd: ["GoDrive sẽ liên hệ", "To be arranged"],
    payMethodTitle: ["Hình thức thanh toán *", "Payment method *"],
    payMethodRequired: ["Vui lòng chọn hình thức thanh toán", "Please choose a payment method"],
    payMethodHint: ["Bạn thanh toán theo hình thức này sau khi GoDrive xác nhận đơn.", "You pay with this method after GoDrive confirms your booking."],
    addressLabel: ["Địa chỉ giao xe", "Delivery address"],
    addrCity: ["Tỉnh/Thành phố", "City"],
    addrDistrict: ["Quận/Huyện", "District"],
    addrWard: ["Phường/Xã", "Ward"],
    addrStreet: ["Đường/Phố", "Street"],
    addrDetail: ["Địa chỉ chi tiết", "Address details"],
    addrDetailPh: ["Số nhà, ngõ/hẻm, tòa nhà...", "House number, alley, building..."],
    addrDetailOtherPh: ["Số nhà và tên đường/phố", "House number and street name"],
    addrPick: ["Chọn {what}", "Choose {what}"],
    addrLoading: ["Đang tải...", "Loading..."],
    addrOtherStreet: ["Không có trong danh sách", "Not in the list"],
    addrLoadFail: ["Không tải được danh sách địa chỉ. Vui lòng chọn lại thành phố.", "Couldn't load the address list. Please choose the city again."],
    addrCarCity: ["Xe này đang ở {city} nên chỉ giao trong {city}.", "This car is in {city}, so it is delivered within {city} only."],
    addrOld: ["Địa chỉ đã lưu trước đây: {address}. Vui lòng chọn lại theo danh sách.", "Previously saved address: {address}. Please choose it again from the lists."],
    addressHint: ["Địa chỉ này sẽ được lưu vào tài khoản khi đặt xe thành công.", "This address is saved to your account once the booking succeeds."],
    addressNone: ["Chưa có địa chỉ giao xe", "No delivery address yet"],
    addressAdd: ["Thêm địa chỉ", "Add address"],
    addressEdit: ["Đổi địa chỉ", "Change address"],
    addressSave: ["Lưu", "Save"],
    addressCancel: ["Hủy", "Cancel"],
    addressSaved: ["Đã lưu địa chỉ giao xe", "Delivery address saved"],
    addressRemoved: ["Đã xóa địa chỉ giao xe", "Delivery address removed"],
    addressRemove: ["Xóa", "Remove"],
    addressEditNote: ["Chỉ áp dụng cho lần đặt sau, đơn đã đặt giữ nguyên địa chỉ cũ.", "Applies to future bookings only; existing bookings keep their address."],
    errAddrDetail: ["Vui lòng nhập địa chỉ chi tiết", "Please enter the address details"],
    errAddrStreet: ["Hãy ghi cả tên đường/phố", "Please include the street name"],
    payQrTitle: ["Quét mã để thanh toán qua {method}", "Scan to pay with {method}"],
    payQrAlt: ["Mã QR minh họa cho {method}, không quét được", "Illustrative QR code for {method}, not scannable"],
    payQrNote: ["Mã QR minh họa cho dự án học tập, không có giá trị thanh toán. Vui lòng không chuyển tiền.", "Illustrative QR code for a learning project. It has no payment value - please do not send money."],
    pay_pending: ["Chưa thanh toán", "Not paid yet"],
    pay_paid: ["Đã thanh toán", "Paid"],
    pay_refunded: ["Đã hoàn tiền", "Refunded"],
    authLogin: ["Đăng nhập", "Sign in"],
    authRegister: ["Đăng ký", "Sign up"],
    authLoginTitle: ["Đăng nhập", "Welcome back"],
    authLoginDesc: ["Nhập email và mật khẩu bạn đã đăng ký", "Enter the email and password you signed up with"],
    authRegisterTitle: ["Tạo tài khoản", "Create an account"],
    authRegisterDesc: ["Đăng ký bằng email để đặt xe nhanh hơn", "Sign up with your email to book faster"],
    authPassword: ["Mật khẩu", "Password"],
    authPasswordPh: ["Ít nhất 6 ký tự", "At least 6 characters"],
    authNoVerify: ["Đăng ký xong là dùng được ngay, không cần xác nhận email.", "Your account works right away - no email confirmation needed."],
    authLogout: ["Đăng xuất", "Sign out"],
    pwdLabel: ["Mật khẩu", "Password"],
    pwdHint: ["Nên đổi ngay nếu bạn đang dùng mật khẩu tạm do GoDrive cấp", "Change it now if you are using a temporary password from GoDrive"],
    pwdChange: ["Đổi mật khẩu", "Change password"],
    pwdOld: ["Mật khẩu hiện tại", "Current password"],
    pwdNew: ["Mật khẩu mới", "New password"],
    pwdAgain: ["Nhập lại mật khẩu mới", "Repeat the new password"],
    pwdMismatch: ["Hai lần nhập mật khẩu mới không giống nhau", "The new passwords do not match"],
    pwdSame: ["Mật khẩu mới phải khác mật khẩu hiện tại", "The new password must be different"],
    pwdNeedOld: ["Vui lòng nhập mật khẩu hiện tại", "Please enter your current password"],
    pwdChanged: ["Đã đổi mật khẩu", "Password changed"],
    authLoggedIn: ["Chào {name}, bạn đã đăng nhập!", "Welcome back, {name}!"],
    authRegistered: ["Tạo tài khoản thành công. Chào {name}!", "Account created. Welcome, {name}!"],
    authLoggedOut: ["Đã đăng xuất", "Signed out"],
    errPassword: ["Mật khẩu ít nhất 6 ký tự", "Password must be at least 6 characters"],
    accountHi: ["Chào {name}", "Hi {name}"],
    accountLoading: ["Đang tải đơn của bạn...", "Loading your bookings..."],
    accountNoBooking: ["Bạn chưa có đơn nào. Chọn một chiếc xe để bắt đầu!", "You have no bookings yet. Pick a car to get started!"],
    accountBookNow: ["Đặt xe mới", "Book a car"],
    bookingAsAccount: ["Đơn này sẽ được lưu vào tài khoản {email}", "This booking will be saved to {email}"],
    authForgot: ["Quên mật khẩu?", "Forgot password?"],
    authForgotHelp: ["Gọi hotline 0365 551 920, nhân viên GoDrive sẽ xác minh và cấp cho bạn mật khẩu mới ngay trong cuộc gọi.", "Call our hotline 0365 551 920 - GoDrive staff will verify your details and give you a new password during the call."]
};

const PAY_METHOD_EN = { "Tiền mặt": "Cash", "Chuyển khoản": "Bank transfer", "Thẻ tín dụng": "Credit card", "Ví MoMo": "MoMo e-wallet", "ZaloPay": "ZaloPay", "COD": "Cash on delivery", "VNPay": "VNPay QR" };
const payMethod = (m) => (lang === "en" && PAY_METHOD_EN[m]) || m;
// Hình thức thanh toán khách chọn khi đặt xe (khớp với PAYMENT_METHODS ở api/_helpers.php; COD là dữ liệu cũ, không cho chọn mới)
const PAY_METHODS = [
    ["Tiền mặt", "cash"],
    ["Chuyển khoản", "bank"],
    ["Thẻ tín dụng", "card"],
    ["Ví MoMo", "smartphone"],
    ["ZaloPay", "smartphone"],
    ["VNPay", "qr"]
];

// Dịch thông báo lỗi trả về từ API (server luôn trả tiếng Việt)
const SERVER_ERRORS_EN = {
    "Thiếu thông tin đặt xe": "Missing booking information",
    "Email không hợp lệ": "Invalid email address",
    "Số điện thoại không hợp lệ": "Invalid phone number",
    "Số điện thoại phải gồm 10 số, bắt đầu bằng 03, 05, 07, 08 hoặc 09": "Enter a 10-digit mobile number starting with 03, 05, 07, 08 or 09",
    "Họ tên chỉ được chứa chữ cái, ít nhất 2 chữ": "Name can only contain letters, at least 2",
    "Họ tên tối đa 100 ký tự": "Name can have at most 100 characters",
    "Email tối đa 150 ký tự": "Email can have at most 150 characters",
    "Chỉ nhận đặt xe trước tối đa 1 năm": "Bookings can be made up to 1 year ahead",
    "Địa chỉ chi tiết phải có số nhà hoặc tên tòa nhà": "Please include a house number or building name",
    "Mật khẩu quá dài (tối đa 72 ký tự)": "Password can have at most 72 characters",
    "Mật khẩu mới quá dài (tối đa 72 ký tự)": "The new password can have at most 72 characters",
    "Mật khẩu không được chỉ gồm khoảng trắng": "Password cannot be only spaces",
    "Mật khẩu mới không được chỉ gồm khoảng trắng": "The new password cannot be only spaces",
    "Ngày không hợp lệ": "Invalid date",
    "Ngày nhận xe không được ở quá khứ": "Pick-up date cannot be in the past",
    "Ngày trả xe phải sau ngày nhận xe": "Return date must be after pick-up date",
    "Thời gian thuê tối đa 90 ngày": "The maximum rental period is 90 days",
    "Không tìm thấy xe": "Car not found",
    "Xe không khả dụng": "This car is not available",
    "Xe đã có đơn trong khoảng thời gian này": "This car is already booked for these dates",
    "Vui lòng chọn địa chỉ giao xe": "Please choose the delivery address",
    "Vui lòng chọn Tỉnh/Thành phố": "Please choose a city",
    "GoDrive chỉ giao xe tại Hà Nội, Đà Nẵng và TP. Hồ Chí Minh": "GoDrive delivers in Hanoi, Da Nang and Ho Chi Minh City only",
    "Vui lòng chọn Quận/Huyện": "Please choose a district",
    "Vui lòng chọn Phường/Xã": "Please choose a ward",
    "Vui lòng chọn Đường/Phố": "Please choose a street",
    "Vui lòng nhập địa chỉ chi tiết": "Please enter the address details",
    "Địa chỉ chi tiết tối đa 100 ký tự": "Address details can have at most 100 characters",
    "Hãy ghi tên đường/phố trong địa chỉ chi tiết": "Please include the street name in the address details",
    "Máy chủ thiếu dữ liệu địa chỉ": "The server is missing its address data",
    "Xe có lịch bảo dưỡng trong khoảng thời gian này": "This car has maintenance scheduled in this period",
    "Bạn đang có 3 đơn chờ duyệt. Hãy đợi GoDrive xác nhận hoặc hủy bớt đơn trước khi đặt thêm": "You already have 3 pending bookings. Wait for confirmation or cancel one before booking again",
    "Đơn đã được duyệt, vui lòng gọi GoDrive để hủy": "This booking is already confirmed, please call GoDrive to cancel it",
    "Đơn này đã được hủy": "This booking is already cancelled",
    "Bạn nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút": "Too many wrong attempts. Please try again in 15 minutes",
    "Phiên đăng nhập đã hết hạn": "Your session has expired. Please sign in again",
    "Chưa đăng nhập": "Please sign in first",
    "Token không hợp lệ": "Your session has expired. Please sign in again",
    "Không có quyền truy cập": "You don't have access to this",
    "Tài khoản không tồn tại": "This account no longer exists",
    "Thiếu thông tin đăng ký": "Missing sign-up information",
    "Mật khẩu ít nhất 6 ký tự": "Password must be at least 6 characters",
    "Mật khẩu mới ít nhất 6 ký tự": "The new password must be at least 6 characters",
    "Mật khẩu hiện tại không đúng": "Your current password is incorrect",
    "Mật khẩu mới phải khác mật khẩu hiện tại": "The new password must be different",
    "Email này đã được đăng ký": "This email is already registered",
    "Thiếu email hoặc mật khẩu": "Missing email or password",
    "Email hoặc mật khẩu không đúng": "Incorrect email or password",
    "Vui lòng chọn hình thức thanh toán": "Please choose a payment method",
    "Hình thức thanh toán không hợp lệ": "Please choose a valid payment method",
    "Không ghi được dữ liệu": "Couldn't save data. Please try again."
};

const CITY_EN = { "Hà Nội": "Hanoi", "TP. Hồ Chí Minh": "Ho Chi Minh City", "Đà Nẵng": "Da Nang" };

let lang = store(LANG_KEY) === "en" ? "en" : "vi";
const viOriginal = new Map();

function t(key, vars = {}) {
    const pair = STR[key];
    let text = pair ? pair[lang === "en" ? 1 : 0] : key;
    for (const [k, v] of Object.entries(vars)) text = text.replaceAll(`{${k}}`, v);
    return text;
}

const serverMsg = (msg) => (lang === "en" && SERVER_ERRORS_EN[msg]) || msg;
const city = (name) => (lang === "en" && CITY_EN[name]) || name;
const locale = () => (lang === "en" ? "en-US" : "vi-VN");

function money(value) {
    return new Intl.NumberFormat(locale()).format(Number(value) || 0) + " ₫";
}

function fmtDate(value) {
    if (!value) return "";
    const d = new Date(String(value).length === 10 ? value + "T00:00:00" : value);
    if (isNaN(d)) return value;
    return d.toLocaleDateString(locale(), { day: "2-digit", month: "short", year: "numeric" });
}

function applyStaticTranslations() {
    $$("[data-i18n], [data-i18n-html], [data-i18n-aria]").forEach(el => {
        if (!viOriginal.has(el)) {
            viOriginal.set(el, {
                text: el.dataset.i18n ? el.textContent : null,
                html: el.dataset.i18nHtml ? el.innerHTML : null,
                aria: el.dataset.i18nAria ? el.getAttribute("aria-label") : null
            });
        }
        const orig = viOriginal.get(el);
        if (el.dataset.i18n) el.textContent = lang === "en" ? (EN_STATIC[el.dataset.i18n] ?? orig.text) : orig.text;
        if (el.dataset.i18nHtml) el.innerHTML = lang === "en" ? (EN_STATIC[el.dataset.i18nHtml] ?? orig.html) : orig.html;
        if (el.dataset.i18nAria) {
            const label = lang === "en" ? (EN_STATIC[el.dataset.i18nAria] ?? orig.aria) : orig.aria;
            el.setAttribute("aria-label", label);
            // Nút chỉ có icon trên thanh menu: hiện chú thích khi rê chuột
            if (el.closest(".nav-actions")) el.title = label;
        }
    });
    document.documentElement.lang = lang;
    document.title = t("pageTitle");
    $('meta[name="description"]')?.setAttribute("content", t("metaDesc"));
    $("#langLabel").textContent = lang === "en" ? "VI" : "EN";
}

function setLang(next) {
    lang = next;
    store(LANG_KEY, lang);
    applyStaticTranslations();
    updateSearchHint();
    if (cars.length || loadFailed) renderCars();
    if (!$("#bookingModal").classList.contains("hidden") && bookingCarId != null) {
        if ($("#bookingForm")) openBooking(bookingCarId, true);
    }
    renderAuthUI();
    if (!$("#authModal").classList.contains("hidden")) renderAuth(true);
    if (!$("#accountModal").classList.contains("hidden")) renderAccount();
    if (!$("#helpModal").classList.contains("hidden")) renderHelp();
    if (!$("#carModal").classList.contains("hidden") && detailCarId != null) openCarDetail(detailCarId, true);
    if (!$("#disclaimerModal").classList.contains("hidden")) {
        renderDisclaimer();
        $("#discLang")?.focus({ preventScroll: true });
    }
}

/* ================== Chế độ sáng / tối ================== */

function currentTheme() {
    return document.documentElement.getAttribute("data-theme") === "dark" ? "dark" : "light";
}

const reducedMotion = () => window.matchMedia?.("(prefers-reduced-motion: reduce)").matches === true;

function setTheme(theme, persist = true) {
    const root = document.documentElement;
    const apply = () => {
        root.setAttribute("data-theme", theme);
        $('meta[name="theme-color"]')?.setAttribute("content", theme === "dark" ? "#0e0d18" : "#5b3fd9");
        if (persist) store(THEME_KEY, theme);
    };
    // View Transitions: trình duyệt chụp ảnh trang trước/sau rồi hòa tan trên GPU, nên mượt
    // dù trang có hàng trăm thẻ xe. Cách cũ gắn transition cho MỌI phần tử nên bị giật.
    if (!document.startViewTransition || reducedMotion()) {
        apply();
        return;
    }
    document.startViewTransition(apply);
}

/* ================== API ================== */

const API = {
    async request(url, options) {
        let res;
        try {
            res = await fetch(url, options);
        } catch (_) {
            throw new Error(t("network"));
        }
        let body = {};
        try { body = await res.json(); } catch (_) { }
        if (!res.ok) {
            // Token hết hạn, đã đổi mật khẩu ở máy khác, hoặc tài khoản bị xóa: thoát phiên cũ để khách đăng nhập lại
            if (res.status === 401 && auth && options?.headers?.Authorization) {
                saveAuth(null);
                body.error = null;
                const expired = new Error(t("sessionExpired"));
                expired.status = 401;
                throw expired;
            }
            const err = new Error(serverMsg(body.error) || t("network"));
            err.status = res.status;   // để phân biệt token hết hạn (401) với lỗi mạng
            err.raw = body.error;      // thông báo gốc tiếng Việt, để biết lỗi thuộc ô nào
            throw err;
        }
        return body;
    },
    post(url, data) {
        return this.request(url, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(data)
        });
    },
    // Kèm ngày thuê: server trả thêm "bookable" cho biết từng xe còn trống trong những ngày đó không
    getCars(startDate, endDate) {
        return this.request("/api/products.php?" + new URLSearchParams({ startDate, endDate }));
    },
    cancelBooking(id) {
        return this.request(`/api/orders.php?action=cancel&id=${Number(id)}`, { method: "PATCH", headers: this.authHeaders() });
    },
    // Đặt xe và xem đơn đều cần token: server lấy email từ token chứ không tin dữ liệu gửi lên
    authHeaders() {
        return auth ? { Authorization: `Bearer ${auth.token}` } : {};
    },
    register(data) {
        return this.post("/api/auth.php?action=register", data);
    },
    signIn(data) {
        return this.post("/api/auth.php?action=login", data);
    },
    me(token) {
        return this.request("/api/auth.php?action=me", {
            headers: { Authorization: `Bearer ${token}` }
        });
    },
    createBooking(data) {
        return this.request("/api/orders.php", {
            method: "POST",
            headers: { "Content-Type": "application/json", ...this.authHeaders() },
            body: JSON.stringify(data)
        });
    },
    saveAddress(address) {
        return this.request("/api/auth.php?action=address", {
            method: "PATCH",
            headers: { "Content-Type": "application/json", ...this.authHeaders() },
            body: JSON.stringify({ address })
        });
    },
    changePassword(oldPassword, newPassword) {
        return this.request("/api/auth.php?action=change-password", {
            method: "POST",
            headers: { "Content-Type": "application/json", ...this.authHeaders() },
            body: JSON.stringify({ oldPassword, newPassword })
        });
    },
    myBookings() {
        return this.request("/api/orders.php?action=lookup", { headers: this.authHeaders() });
    }
};

/* ================== Tiện ích ================== */

let cars = [];
let loadFailed = false;
let activeFilter = "all";
let activeBrand = "all"; // khóa hãng xe (viết thường), "all" = mọi hãng
let bookingCarId = null;
let pendingBookingCarId = null;   // xe khách bấm đặt khi chưa đăng nhập, mở lại sau khi đăng nhập xong
let lastFocused = null;

const todayStr = () => toDateStr(new Date());
// Đặt trước tối đa 1 năm, khớp với api/orders.php
const maxStartStr = () => { const d = new Date(); d.setFullYear(d.getFullYear() + 1); return toDateStr(d); };

function toDateStr(d) {
    const tz = d.getTimezoneOffset() * 60000;
    return new Date(d - tz).toISOString().slice(0, 10);
}

function addDays(dateStr, n) {
    const d = new Date(dateStr + "T00:00:00");
    d.setDate(d.getDate() + n);
    return toDateStr(d);
}

function dateDiff(start, end) {
    const a = new Date(start + "T00:00:00");
    const b = new Date(end + "T00:00:00");
    return Math.max(1, Math.round((b - a) / 86400000));
}

let toastTimer;
function showToast(message, type = "info") {
    const toast = $("#toast");
    const ico = type === "success" ? "check" : type === "error" ? "alert" : "alert";
    toast.className = type;
    toast.innerHTML = `${icon(ico)}<span>${esc(message)}</span>`;
    requestAnimationFrame(() => toast.classList.add("show"));
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove("show"), 3800);
}

function getContact() {
    try { return JSON.parse(store(CONTACT_KEY) || "null") || {}; } catch (_) { return {}; }
}

/* ================== Modal ================== */

function openModal(id) {
    const modal = $("#" + id);
    lastFocused = document.activeElement;
    modal.classList.remove("hidden", "closing");
    document.body.classList.add("no-scroll");
    setTimeout(() => {
        const first = $("input:not([type=hidden]), select, button:not(.modal-close)", modal);
        first?.focus({ preventScroll: true });
    }, 60);
}

function closeModal(id) {
    const modal = $("#" + id);
    if (modal.classList.contains("hidden") || modal.classList.contains("closing")) return;
    modal.classList.add("closing");
    setTimeout(() => {
        modal.classList.add("hidden");
        modal.classList.remove("closing");
        if (!$$(".modal:not(.hidden)").length) document.body.classList.remove("no-scroll");
        lastFocused?.focus?.({ preventScroll: true });
    }, 190);
}

function closeAllModals() {
    // Popup tuyên bố chỉ đóng khi người xem xác nhận đã hiểu
    $$(".modal:not(.hidden):not(#disclaimerModal)").forEach(m => closeModal(m.id));
}

/* ================== Popup tuyên bố dự án học tập ================== */

const DISCLAIMER_KEY = "godrive_disclaimer_ack";

// Hiện mỗi lần vào web (mỗi phiên trình duyệt); tải lại trang trong cùng phiên thì không hiện lại
function disclaimerAcked() {
    try { return sessionStorage.getItem(DISCLAIMER_KEY) === "1"; } catch (_) { return false; }
}

function renderDisclaimer() {
    const checked = $("#discAgree")?.checked || false;
    $("#disclaimerContent").innerHTML = `
        <div class="modal-logo">
            <span class="modal-icon disc-icon" aria-hidden="true">🎓</span>
            <h2 id="discTitle">${esc(t("discTitle"))}</h2>
            <p>${esc(t("discSub"))}</p>
        </div>
        <ul class="disc-list" id="discBody">
            ${[["disc1", "zap"], ["disc2", "tag"], ["disc3", "shield"], ["disc4", "car"]].map(([k, ic]) => `<li>${icon(ic)}<span>${t(k)}</span></li>`).join("")}
        </ul>
        <label class="disc-check"><input type="checkbox" id="discAgree" ${checked ? "checked" : ""}><span>${esc(t("discAgree"))}</span></label>
        <button class="btn btn-primary full btn-large" id="discOk" ${checked ? "" : "disabled"}>${esc(t("discOk"))} ${icon("arrow")}</button>
        <div class="disc-foot">
            <a href="/disclaimer.html">${esc(t("demoMore"))}</a>
            <span aria-hidden="true">·</span>
            <button type="button" class="text-link" id="discLang">${icon("globe")} ${esc(t("discLang"))}</button>
        </div>`;
    $("#discAgree").onchange = e => { $("#discOk").disabled = !e.target.checked; };
    $("#discOk").onclick = () => {
        try { sessionStorage.setItem(DISCLAIMER_KEY, "1"); } catch (_) { }
        closeModal("disclaimerModal");
    };
    $("#discLang").onclick = () => setLang(lang === "en" ? "vi" : "en");
}

function initDisclaimer() {
    if (disclaimerAcked()) return;
    renderDisclaimer();
    openModal("disclaimerModal");
}

/* ================== Danh sách xe ================== */

function renderSkeleton() {
    $("#carGrid").innerHTML = Array.from({ length: 4 }, () => `
        <div class="skeleton-card" aria-hidden="true">
            <div class="sk sk-img"></div>
            <div class="sk-body">
                <div class="sk sk-line" style="width:60%"></div>
                <div class="sk sk-line" style="width:85%"></div>
                <div class="sk sk-line" style="width:40%;height:22px"></div>
            </div>
        </div>`).join("");
    $("#carCount").textContent = t("loadingCars");
}

// quiet = true: chỉ cập nhật tình trạng xe (đổi ngày, vừa đặt / hủy đơn), không hiện khung chờ
let carsRequest = 0;
async function loadCars(quiet = false) {
    const request = ++carsRequest;
    if (!quiet) renderSkeleton();
    try {
        const list = await API.getCars($("#startDate").value, $("#endDate").value);
        if (request !== carsRequest) return;   // khách đã đổi ngày tiếp, kết quả này cũ rồi
        cars = list;
        loadFailed = false;
    } catch (err) {
        if (request !== carsRequest) return;
        cars = [];
        loadFailed = true;
        showToast(err.message, "error");
    }
    renderCars();
}

// Phần "sân khấu" minh họa xe khi không có ảnh: màu nền theo màu sơn, tên hãng chìm phía sau
function carArtStage(car, opts = {}) {
    const paint = CarArt.COLORS[CarArt.colorKey(car)];
    return `<span class="art-glow" style="--paint:${paint}"></span>
        <span class="art-brand" aria-hidden="true">${esc(car.brand || "GoDrive")}</span>
        <span class="art-floor" aria-hidden="true"></span>
        ${CarArt.svg(car, opts)}`;
}

// Nhãn trên ảnh xe khi xe không trống trong những ngày đang chọn
const busyBadge = (car) => (car.bookable === false ? `<span class="car-status">${esc(t(car.status === "rented" ? "rented" : "fullyBooked"))}</span>` : "");

function carImageBlock(car, extraClass = "", extraHtml = "") {
    const img = safeUrl(car.image);
    const tag = car.featured ? `<span class="car-tag">${icon("star")} ${esc(t("featured"))}</span>` : "";
    const status = busyBadge(car);
    if (img) {
        return `<div class="car-image has-photo ${extraClass}" data-car-id="${Number(car.id)}">${tag}${status}<img src="${esc(img)}" alt="${esc(car.name || "")}" loading="lazy" />${extraHtml}</div>`;
    }
    return `<div class="car-image art ${extraClass}">${tag}${status}${carArtStage(car)}${extraHtml}</div>`;
}

// Ảnh xe lỗi (link hỏng) thì tự chuyển sang hình minh họa
document.addEventListener("error", e => {
    const img = e.target;
    if (!(img instanceof HTMLImageElement)) return;
    const box = img.closest(".car-image.has-photo, .detail-media.has-photo");
    if (!box) return;
    const car = cars.find(c => c.id === Number(box.dataset.carId)) || { name: img.alt };
    box.classList.remove("has-photo");
    box.classList.add("art");
    img.insertAdjacentHTML("afterend", carArtStage(car));
    img.remove();
}, true);

// Số ngày thuê theo ô tìm kiếm (null nếu chưa chọn hợp lệ)
function selectedDays() {
    const s = $("#startDate").value, e = $("#endDate").value;
    return s && e && e > s ? dateDiff(s, e) : null;
}

// Hiệu ứng đếm số tăng dần
function countUp(el, to, duration = 900) {
    if (!el) return;
    const target = Number(to) || 0;
    if (matchMedia("(prefers-reduced-motion: reduce)").matches || target <= 1) { el.textContent = target; return; }
    const start = performance.now();
    const step = now => {
        // Mốc thời gian của khung hình có thể sớm hơn lúc bắt đầu, nên chặn dưới 0 để không ra số âm
        const p = Math.min(1, Math.max(0, (now - start) / duration));
        el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
        if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

const brandKey = (car) => String(car.brand || "").trim().toLowerCase();

function renderBrandChips(base) {
    const box = $("#brandChips");
    if (!box) return;
    // Gom theo hãng không phân biệt hoa thường, giữ cách viết của xe đầu tiên
    const brands = new Map();
    base.forEach(car => {
        const key = brandKey(car);
        if (!key) return;
        if (!brands.has(key)) brands.set(key, { name: String(car.brand).trim(), count: 0 });
        brands.get(key).count++;
    });
    // Hãng đang chọn luôn được giữ lại dù bộ lọc khác khiến nó hết xe
    if (activeBrand !== "all" && !brands.has(activeBrand)) {
        const known = cars.find(c => brandKey(c) === activeBrand);
        brands.set(activeBrand, { name: known ? String(known.brand).trim() : activeBrand, count: 0 });
    }
    const list = [...brands.entries()].sort((a, b) => a[1].name.localeCompare(b[1].name));
    const chip = (key, label, count) => `
        <button class="filter-chip brand-chip ${key === activeBrand ? "active" : ""}" data-brand="${esc(key)}" aria-pressed="${key === activeBrand}">
            ${esc(label)}<span class="chip-count">${count}</span>
        </button>`;
    box.parentElement.classList.toggle("hidden", list.length < 2 && activeBrand === "all");
    box.innerHTML = chip("all", t("allBrands"), base.length) + list.map(([key, b]) => chip(key, b.name, b.count)).join("");
}

const isListed = (car) => car.bookable || car.status !== "maintenance";

function renderCars() {
    const location = $("#locationFilter").value;
    const sort = $("#sortCars").value;

    // Xe đang bảo dưỡng vẫn hiện nếu tới ngày khách chọn thì đã xong
    const visible = cars.filter(isListed);
    let result = visible;
    if (activeFilter !== "all") result = result.filter(car => car.type === activeFilter);
    if (location) result = result.filter(car => car.location === location);

    // Danh sách hãng lấy từ chính dữ liệu xe, số xe mỗi hãng tính theo loại xe và địa điểm đang chọn
    renderBrandChips(result);
    if (activeBrand !== "all") result = result.filter(car => brandKey(car) === activeBrand);

    result = [...result];
    if (sort === "low") result.sort((a, b) => a.price - b.price);
    if (sort === "high") result.sort((a, b) => b.price - a.price);
    if (sort === "featured") result.sort((a, b) => Number(b.featured) - Number(a.featured) || (b.rating || 0) - (a.rating || 0));
    // Xe sẵn sàng luôn hiển thị trước
    result.sort((a, b) => Number(b.bookable) - Number(a.bookable));

    const available = visible.filter(c => c.bookable).length;
    const statEl = $("#statCars");
    if (loadFailed) statEl.textContent = "–";
    else if (statEl.dataset.value !== String(available)) {
        statEl.dataset.value = available;
        countUp(statEl, available);
    }
    $("#carCount").textContent = loadFailed
        ? t("loadFail")
        : t("carCount", { n: result.length, a: result.filter(c => c.bookable).length });

    const days = selectedDays();
    $("#carGrid").innerHTML = result.map((car, i) => {
        const ok = car.bookable;
        const id = Number(car.id);
        const quick = `<button class="quick-view" data-detail="${id}" aria-label="${esc(t("quickView") + ": " + (car.name || ""))}">${icon("eye")}<span>${esc(t("quickView"))}</span></button>`;
        return `
        <article class="car-card ${ok ? "" : "unavailable"} ${car.featured ? "is-featured" : ""}" style="--i:${i}">
            ${carImageBlock(car, "", quick)}
            <div class="car-info">
                <div class="car-name-row">
                    <div>
                        <button class="car-name" data-detail="${id}">${esc(car.name)}</button>
                        <span class="car-brand">${esc(car.brand)} · ${esc(car.type)}</span>
                    </div>
                    <span class="car-rating">${icon("star")} ${esc(car.rating || 4.8)}</span>
                </div>
                <div class="car-meta">
                    <span>${icon("users")} ${esc(t("seats", { n: car.seats }))}</span>
                    <span>${icon("gear")} ${esc(t("auto"))}</span>
                    <span>${icon("pin")} ${esc(city(car.location))}</span>
                </div>
                <div class="car-bottom">
                    <div class="price"><strong>${esc(money(car.price))}</strong><small>${esc(t("perDay"))}</small>
                        ${days > 1 && ok ? `<span class="price-est">${icon("calendar")} ${esc(t("estLine", { n: days, total: money(car.price * days) }))}</span>` : ""}
                    </div>
                    ${ok
                ? `<button class="btn btn-primary" data-book="${Number(car.id)}">${esc(t("book"))}</button>`
                : `<button class="btn btn-outline" disabled>${esc(t("unavailable"))}</button>`}
                </div>
            </div>
        </article>`;
    }).join("");

    $("#emptyCars").classList.toggle("hidden", result.length > 0 || loadFailed);
    renderExtras(visible);
}

/* ================== Hero, hãng xe, thành phố ================== */

const DEFAULT_CITIES = ["Hà Nội", "TP. Hồ Chí Minh", "Đà Nẵng"];
const CITY_HUES = { "Hà Nội": 258, "TP. Hồ Chí Minh": 22, "Đà Nẵng": 190 };

function renderExtras(visible) {
    const avail = visible.filter(c => c.bookable);
    // Đánh giá trung bình và giá thấp nhất trên hero lấy từ dữ liệu thật
    const rated = visible.filter(c => Number(c.rating) > 0);
    if (rated.length) $("#heroRating").textContent = (rated.reduce((s, c) => s + Number(c.rating), 0) / rated.length).toFixed(1);
    const minPrice = avail.length ? Math.min(...avail.map(c => Number(c.price) || 0)) : 0;
    $("#heroFrom").textContent = minPrice ? money(minPrice) : "–";

    renderMarquee();
    renderCities(visible);
}

function renderMarquee() {
    const track = $("#brandMarquee");
    if (!track) return;
    const brands = new Map();
    cars.filter(isListed).forEach(c => {
        const key = brandKey(c);
        if (!key) return;
        if (!brands.has(key)) brands.set(key, { name: String(c.brand).trim(), count: 0 });
        brands.get(key).count++;
    });
    const list = [...brands.entries()].sort((a, b) => a[1].name.localeCompare(b[1].name));
    track.closest(".brands-strip").classList.toggle("hidden", list.length === 0);
    if (!list.length) return;
    const item = ([key, b], hidden) => `
        <button class="marquee-item" data-brand-jump="${esc(key)}" ${hidden ? 'tabindex="-1" aria-hidden="true"' : ""}>
            <span class="mq-mark">${BrandLogos.mark(b.name)}</span>
            <span class="mq-name">${esc(b.name)}</span>
            <small>${esc(t("brandCars", { n: b.count }))}</small>
        </button>`;
    // Lặp danh sách cho đủ dài rồi nhân đôi để chạy vòng liền mạch
    let row = [...list];
    while (row.length < 8) row = row.concat(list);
    track.innerHTML = row.map(b => item(b, false)).join("") + row.map(b => item(b, true)).join("");
    track.style.setProperty("--mq-duration", `${row.length * 4}s`);
}

function renderCities(visible) {
    const grid = $("#cityGrid");
    if (!grid) return;
    const names = [...DEFAULT_CITIES];
    visible.forEach(c => { if (c.location && !names.includes(c.location)) names.push(c.location); });
    const citiesEl = $("#statCities");
    if (citiesEl && citiesEl.dataset.value !== String(names.length)) {
        citiesEl.dataset.value = names.length;
        countUp(citiesEl, names.length);
    }
    grid.innerHTML = names.map((name, i) => {
        const here = visible.filter(c => c.location === name);
        const ready = here.filter(c => c.bookable);
        const min = ready.length ? Math.min(...ready.map(c => Number(c.price) || 0)) : 0;
        const show = [...(ready.length ? ready : here)].sort((a, b) => Number(b.featured) - Number(a.featured) || (b.rating || 0) - (a.rating || 0))[0];
        const hue = CITY_HUES[name] ?? (i * 67) % 360;
        return `
        <button class="city-card" style="--hue:${hue};--i:${i}" data-city="${esc(name)}">
            <span class="city-top">
                <span class="city-pin">${icon("pin")}</span>
                <span class="city-count">${esc(ready.length ? t("cityCars", { n: ready.length }) : t("cityNone"))}</span>
            </span>
            <strong class="city-name">${esc(city(name))}</strong>
            <span class="city-from">${min ? esc(t("cityFrom", { price: money(min) })) : "&nbsp;"}</span>
            <span class="city-cta">${esc(t("cityView"))} ${icon("arrow")}</span>
            ${show ? `<span class="city-car" aria-hidden="true">${CarArt.svg(show)}</span>` : ""}
        </button>`;
    }).join("");
}

function jumpToCars() {
    $("#cars").scrollIntoView({ behavior: "smooth" });
}

/* ================== Chi tiết xe ================== */

let detailCarId = null;

function openCarDetail(carId, keep = false) {
    const car = cars.find(c => c.id === carId);
    if (!car) return;
    detailCarId = carId;
    const ok = car.bookable;
    const img = safeUrl(car.image);
    const days = selectedDays() || 1;
    const spec = (ic, label, value) => `<div class="spec">${icon(ic)}<div><small>${esc(label)}</small><strong>${esc(value)}</strong></div></div>`;
    const similar = cars
        .filter(c => c.id !== car.id && c.bookable && (c.type === car.type || c.location === car.location))
        .sort((a, b) => Number(b.type === car.type) - Number(a.type === car.type) || Math.abs(a.price - car.price) - Math.abs(b.price - car.price))
        .slice(0, 3);

    $("#carDetail").innerHTML = `
        <div class="detail-media ${img ? "has-photo" : "art"}" data-car-id="${Number(car.id)}">
            ${car.featured ? `<span class="car-tag">${icon("star")} ${esc(t("featured"))}</span>` : ""}
            ${busyBadge(car)}
            ${img ? `<img src="${esc(img)}" alt="${esc(car.name || "")}" />` : carArtStage(car)}
        </div>
        <div class="detail-body">
            <div class="detail-head">
                <div>
                    <span class="car-brand">${esc(car.brand)} · ${esc(car.type)}</span>
                    <h2 id="carDetailTitle">${esc(car.name)}</h2>
                </div>
                <span class="car-rating">${icon("star")} ${esc(car.rating || 4.8)}</span>
            </div>
            <div class="spec-grid">
                ${spec("users", t("specSeats"), t("seats", { n: car.seats }))}
                ${spec("car", t("specType"), car.type || "")}
                ${spec("gear", t("specGear"), t("auto"))}
                ${spec("pin", t("specLocation"), city(car.location))}
            </div>
            <p class="form-section-title">${esc(t("includedTitle"))}</p>
            <ul class="inc-list">
                ${["inc1", "inc2", "inc3", "inc4"].map(k => `<li>${icon("check")}<span>${esc(t(k))}</span></li>`).join("")}
            </ul>
            <div class="detail-price">
                <div><small>${esc(t("dailyRate"))}</small><strong>${esc(money(car.price))}<em>${esc(t("perDay"))}</em></strong></div>
                <div><small>${esc(t("estTotal", { n: days }))}</small><strong class="accent">${esc(money(car.price * days))}</strong></div>
            </div>
            ${ok
            ? `<button class="btn btn-primary full btn-large" data-book="${Number(car.id)}">${esc(t("bookThis"))} ${icon("arrow")}</button>`
            : `<button class="btn btn-outline full btn-large" disabled>${esc(t("unavailable"))}</button>`}
            ${similar.length ? `
            <p class="form-section-title">${esc(t("similar"))}</p>
            <div class="similar-list">
                ${similar.map(c => `
                <button class="similar-item" data-detail="${Number(c.id)}">
                    <span class="similar-thumb">${safeUrl(c.image) ? `<img src="${esc(safeUrl(c.image))}" alt="" loading="lazy" />` : CarArt.svg(c)}</span>
                    <span class="similar-info"><strong>${esc(c.name)}</strong><small>${esc(money(c.price))}${esc(t("perDay"))}</small></span>
                    ${icon("arrow")}
                </button>`).join("")}
            </div>` : ""}
        </div>`;
    if (!keep) openModal("carModal");
    $("#carModal .modal-box").scrollTop = 0;
}

/* ================== Tìm kiếm ================== */

function syncDateInputs() {
    const start = $("#startDate");
    const end = $("#endDate");
    start.min = todayStr();
    start.max = maxStartStr();
    if (!start.value || start.value < start.min) start.value = start.min;
    if (start.value > start.max) start.value = start.max;
    end.min = addDays(start.value, 1);
    end.max = addDays(start.value, 90);
    if (!end.value || end.value <= start.value) end.value = addDays(start.value, 1);
    if (end.value > end.max) end.value = end.max;
    updateSearchHint();
}

function updateSearchHint() {
    const s = $("#startDate").value, e = $("#endDate").value;
    if (s && e) $("#searchHint").innerHTML = t("hint", { n: dateDiff(s, e) });
}

/* ================== Đặt xe ================== */

function field(id, label, input, extra = "") {
    return `<label class="field ${extra}"><span class="field-label">${esc(label)}</span>${input}</label>`;
}

// trip: giữ lại ngày đã chọn khi cần vẽ lại form bằng thông tin tài khoản mới đăng nhập
function openBooking(carId, keepValues = false, trip = null) {
    const car = cars.find(item => item.id === carId);
    if (!car || (!car.bookable && !keepValues)) {
        showToast(t("notAvailableToast"), "error");
        return;
    }
    // Đặt xe cần tài khoản: nhớ lại xe đang chọn rồi mở popup đăng nhập,
    // đăng nhập xong sẽ tự mở lại đúng form đặt xe này.
    if (!auth) {
        pendingBookingCarId = carId;
        showToast(t("needLogin"));
        openAuth("login", true);
        return;
    }

    // Giữ lại dữ liệu đang nhập khi đổi ngôn ngữ, nếu không thì lấy thông tin đã lưu lần trước
    const prev = keepValues && $("#bookingForm") ? {
        name: $("#b_name").value, phone: $("#b_phone").value, email: $("#b_email").value,
        start: $("#bookingStart").value, end: $("#bookingEnd").value,
        payMethod: $("#bookingPayMethod").value, address: addrForms.b_addr
    } : null;
    // Tới đây chắc chắn đã đăng nhập: luôn điền theo tài khoản
    const saved = { name: auth.customer.name, phone: auth.customer.phone, email: auth.customer.email };
    const start = prev?.start || trip?.start || $("#startDate").value || todayStr();
    const end = prev?.end || trip?.end || $("#endDate").value || addDays(start, 1);
    // Xe ở đâu giao ở đó: thành phố được chọn sẵn theo xe, các cấp còn lại lấy từ địa chỉ đã lưu nếu cùng thành phố
    const address = prev?.address || newAddress({ city: car.location, onlyCity: car.location });

    bookingCarId = carId;
    $("#bookingContent").innerHTML = `
    <div class="booking-head">
        ${carImageBlock(car)}
        <div>
            <h2>${esc(car.name)}</h2>
            <p>${esc(car.brand)} · ${esc(car.type)} · ${esc(t("seats", { n: car.seats }))}</p>
            <span class="price-chip">${esc(money(car.price))}${esc(t("perDay"))}</span>
        </div>
    </div>
    <form id="bookingForm" novalidate>
        <input type="hidden" id="bookingCarId" value="${Number(car.id)}">
        <p class="form-section-title">${esc(t("contactInfo"))}</p>
        <div class="form-grid">
            ${field("b_name", t("fullName") + " *", `<input type="text" id="b_name" required autocomplete="name" maxlength="100" placeholder="${esc(t("namePh"))}" value="${esc(cleanName(prev?.name ?? saved.name ?? ""))}">`)}
            ${field("b_phone", t("phone") + " *", `<input type="tel" id="b_phone" required autocomplete="tel" inputmode="numeric" maxlength="${PHONE_MAX}" placeholder="0912345678" value="${esc(cleanPhone(prev?.phone ?? saved.phone ?? ""))}">`)}
        </div>
        ${field("b_email", "Email *", `<input type="email" id="b_email" required autocomplete="email" readonly value="${esc(auth.customer.email)}">`)}
        <p class="form-note account-note">${icon("check")}<span>${esc(t("bookingAsAccount", { email: auth.customer.email }))}</span></p>
        <p class="form-section-title">${esc(t("tripInfo"))}</p>
        <div class="form-grid">
            ${field("bookingStart", t("pickupDate"), `<input type="date" id="bookingStart" value="${esc(start)}" min="${todayStr()}" max="${maxStartStr()}" required>`)}
            ${field("bookingEnd", t("returnDate"), `<input type="date" id="bookingEnd" value="${esc(end)}" min="${esc(addDays(start, 1))}" max="${esc(addDays(start, 90))}" required>`)}
        </div>
        <p class="form-section-title">${esc(t("addressLabel"))}</p>
        ${addressFields("b_addr", address)}
        <p class="form-note account-note">${icon("car")}<span>${esc(t("addrCarCity", { city: city(car.location) }))}</span></p>
        <p class="form-note account-note">${icon("pin")}<span>${esc(t("addressHint"))}</span></p>
        <p class="form-section-title" id="payMethodTitle">${esc(t("payMethodTitle"))}</p>
        <input type="hidden" id="bookingPayMethod" value="${esc(prev?.payMethod || "")}">
        <div class="pay-methods" id="bookingPayMethods" role="radiogroup" aria-labelledby="payMethodTitle">${renderPayMethods(prev?.payMethod || "")}</div>
        <div id="bookingPayQr" aria-live="polite">${renderPayQr(prev?.payMethod || "")}</div>
        <p class="pay-methods-hint">${esc(t("payMethodHint"))}</p>
        <div class="booking-summary">
            <div class="summary-row"><span>${esc(t("dailyRate"))}</span><span>${esc(money(car.price))}</span></div>
            <div class="summary-row"><span>${esc(t("rentalDays"))}</span><span id="bookingDays"></span></div>
            <div class="summary-row total"><span>${esc(t("total"))}</span><strong id="bookingTotal"></strong></div>
        </div>
        <button class="btn btn-primary full btn-large" type="submit" id="b_submitBtn">${esc(t("confirmBooking"))} ${icon("arrow")}</button>
        <p class="form-note">${icon("shield")}<span>${esc(t("bookingNote"))}</span></p>
        <p class="form-note demo-note">${icon("alert")}<span>${esc(t("demoNote"))} <a href="/disclaimer.html" target="_blank" rel="noopener">${esc(t("demoMore"))}</a></span></p>
    </form>`;

    if (!keepValues || $("#bookingModal").classList.contains("hidden")) openModal("bookingModal");
    updateBookingTotal(false);
    mountAddress("b_addr", prev ? "" : auth.customer.address);

    $("#bookingStart").addEventListener("change", () => {
        const s = $("#bookingStart"), e = $("#bookingEnd");
        if (!s.value) return;   // ô ngày bị xóa trống: báo lỗi khi bấm đặt xe
        e.min = addDays(s.value, 1);
        e.max = addDays(s.value, 90);
        if (e.value <= s.value) e.value = addDays(s.value, 1);
        updateBookingTotal();
    });
    $("#bookingEnd").addEventListener("change", updateBookingTotal);
    $("#bookingPayMethods").addEventListener("click", e => {
        const btn = e.target.closest("[data-pay-method]");
        if (!btn) return;
        const m = btn.dataset.payMethod;
        $("#bookingPayMethod").value = m;
        $$("#bookingPayMethods [data-pay-method]").forEach(b => {
            const on = b.dataset.payMethod === m;
            b.classList.toggle("active", on);
            b.setAttribute("aria-checked", String(on));
        });
        $("#bookingPayMethods").classList.remove("invalid");
        $(".pay-methods-error")?.remove();
        $("#bookingPayQr").innerHTML = renderPayQr(m);
    });
    $$("#bookingForm > .form-grid input:not(#b_name):not(#b_phone), #b_email").forEach(inp => inp.addEventListener("input", () => clearError(inp)));
    restrictInput($("#b_name"), cleanName, "errNameChars");
    restrictInput($("#b_phone"), cleanPhone, "errPhoneChars");
    $("#bookingForm").addEventListener("submit", submitBooking);
}

function renderPayMethods(selected) {
    return PAY_METHODS.map(([m, ic]) => {
        const on = m === selected;
        return `<button type="button" class="pay-method ${on ? "active" : ""}" role="radio" aria-checked="${on}" data-pay-method="${esc(m)}">${icon(ic)}<span>${esc(payMethod(m))}</span></button>`;
    }).join("");
}

/* Mã QR GIẢ, chỉ để minh họa: hoa văn sinh từ tên hình thức thanh toán, KHÔNG phải mã QR thật.
   Không chứa số tài khoản hay đường dẫn nào nên có quét cũng không ra gì, tránh khách chuyển tiền nhầm. */
function fakeQrSvg(seedText) {
    const N = 29;
    let seed = 2166136261;
    for (const ch of seedText) seed = Math.imul(seed ^ ch.codePointAt(0), 16777619) >>> 0;
    const rand = () => {
        seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
        return seed / 4294967296;
    };
    const corners = [[0, 0], [N - 7, 0], [0, N - 7]];
    let path = "";
    for (let y = 0; y < N; y++) {
        for (let x = 0; x < N; x++) {
            const on = rand() < 0.48;
            const nearCorner = corners.some(([cx, cy]) => x >= cx - 1 && x <= cx + 7 && y >= cy - 1 && y <= cy + 7);
            const nearBadge = x >= 7 && x <= 21 && y >= 11 && y <= 17;   // chừa chỗ cho nhãn DEMO
            if (on && !nearCorner && !nearBadge) path += `M${x} ${y}h1v1h-1z`;
        }
    }
    const eyes = corners.map(([x, y]) =>
        `<path fill-rule="evenodd" d="M${x} ${y}h7v7h-7zM${x + 1} ${y + 1}v5h5v-5z"/><path d="M${x + 2} ${y + 2}h3v3h-3z"/>`).join("");
    return `<svg viewBox="-2 -2 ${N + 4} ${N + 4}" shape-rendering="crispEdges" aria-hidden="true"><g fill="#17142b"><path d="${path}"/>${eyes}</g><text x="${N / 2}" y="16.2" text-anchor="middle" font-size="4.6" font-weight="800" fill="#c62828">DEMO</text></svg>`;
}

// Chỉ hiện khi khách chọn hình thức không dùng tiền mặt
function renderPayQr(method) {
    if (!method || method === "Tiền mặt") return "";
    const name = payMethod(method);
    return `<figure class="pay-qr">
        <div class="pay-qr-code" role="img" aria-label="${esc(t("payQrAlt", { method: name }))}">${fakeQrSvg(method)}</div>
        <figcaption>
            <strong>${esc(t("payQrTitle", { method: name }))}</strong>
            <span class="pay-qr-note">${esc(t("payQrNote"))}</span>
        </figcaption>
    </figure>`;
}

function updateBookingTotal(animate = true) {
    const car = cars.find(item => item.id === Number($("#bookingCarId").value));
    if (!car) return;
    const s = $("#bookingStart").value, e = $("#bookingEnd").value;
    const days = s && e && e > s ? dateDiff(s, e) : 1;
    $("#bookingDays").textContent = t("days", { n: days });
    const total = $("#bookingTotal");
    total.textContent = money(car.price * days);
    if (animate) {
        total.classList.remove("bump");
        void total.offsetWidth;
        total.classList.add("bump");
    }
}

function setError(input, message) {
    input.classList.add("invalid");
    input.setAttribute("aria-invalid", "true");
    let err = input.parentElement.querySelector(".field-error");
    if (!err) {
        err = document.createElement("span");
        err.className = "field-error";
        input.after(err);
    }
    err.textContent = message;
}

// Lỗi chỉ server mới biết (trùng email, sai mật khẩu...) cũng hiện ngay dưới ô tương ứng; không có ô thì hiện thông báo
function showServerError(err, fields = {}) {
    const input = fields[err.raw] && $(fields[err.raw]);
    if (!input) return showToast(err.message, "error");
    setError(input, err.message);
    input.focus();
}

function clearError(input) {
    input.classList.remove("invalid");
    input.removeAttribute("aria-invalid");
    input.parentElement.querySelector(".field-error")?.remove();
}

/* Quy tắc nhập, khớp với api/_helpers.php: họ tên chỉ gồm chữ cái (có dấu) và khoảng trắng;
   số di động Việt Nam 10 số; email có tên miền; mật khẩu 6-72 byte */
const PHONE_MAX = 15;   // cho dán được dạng +84 912 345 678, cleanPhone đổi về 0912345678
const NAME_RE = /^\p{L}+(?: \p{L}+)*$/u;
const PHONE_RE = /^0[35789]\d{8}$/;
const EMAIL_RE = /^[A-Za-z0-9_%+-]+(\.[A-Za-z0-9_%+-]+)*@([A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/;

const nameError = (v) => (!v ? t("errName") : !NAME_RE.test(v) ? t("errNameChars") : v.replace(/ /g, "").length < 2 ? t("errNameShort") : "");
const phoneError = (v) => (!v ? t("errPhoneEmpty") : PHONE_RE.test(v) ? "" : t("errPhone"));
const emailError = (v) => (!v ? t("errEmailEmpty") : EMAIL_RE.test(v) && v.length <= 150 ? "" : t("errEmail"));
function newPasswordError(v) {
    if (!v) return t("errPasswordEmpty");
    if (new TextEncoder().encode(v).length < 6) return t("errPassword");
    if (new TextEncoder().encode(v).length > 72) return t("errPasswordLong");
    return v.trim() ? "" : t("errPasswordBlank");
}

/* ================== Chọn địa chỉ: thành phố > quận/huyện > phường/xã > đường/phố > chi tiết ================== */

// Khớp với SERVICE_CITIES và require_address() trong api/_helpers.php.
// Danh sách từng thành phố nằm ở js/addr/*.json, chỉ tải khi khách chọn thành phố đó.
const ADDRESS_CITIES = { "Hà Nội": "hn", "TP. Hồ Chí Minh": "hcm", "Đà Nẵng": "dn" };
const ADDRESS_OTHER = "khac";
const ADDRESS_LEVELS = ["city", "district", "ward", "street"];
const ADDRESS_LABELS = { city: "addrCity", district: "addrDistrict", ward: "addrWard", street: "addrStreet" };

const addressData = {};   // dữ liệu đã tải, theo tên file
const addrForms = {};     // giá trị đang chọn của từng form: b_addr (đặt xe), acc_addr (tài khoản)

function loadAddressCity(name) {
    const file = ADDRESS_CITIES[name];
    if (!file) return Promise.resolve(null);
    if (!addressData[file]) {
        addressData[file] = fetch(`/js/addr/${file}.json?v=${encodeURIComponent(APP_VERSION)}`)
            .then(res => {
                if (!res.ok) throw new Error("HTTP " + res.status);
                return res.json();
            })
            .catch(err => { delete addressData[file]; throw err; });   // lần chọn sau sẽ tải lại
    }
    return addressData[file];
}

// onlyCity: chỉ cho chọn đúng thành phố này (đặt xe: thành phố của xe)
const newAddress = (init = {}) => ({ city: "", district: "", ward: "", street: "", detail: "", onlyCity: "", touched: false, note: "", ...init });

// Tách địa chỉ đã lưu "chi tiết, phố, phường, quận, thành phố" về từng cấp; null nếu là địa chỉ gõ tay kiểu cũ
async function parseAddress(text) {
    const parts = String(text || "").split(", ");
    const cityName = parts.pop();
    if (!ADDRESS_CITIES[cityName]) return null;
    const data = await loadAddressCity(cityName);
    const districtName = parts.pop(), ward = parts.pop();
    const district = data.districts.find(d => d.name === districtName);
    if (!district?.wards.includes(ward) || !parts.length) return null;
    const street = parts.length > 1 && district.streets.includes(parts[parts.length - 1]) ? parts.pop() : ADDRESS_OTHER;
    return { city: cityName, district: districtName, ward, street, detail: parts.join(", ") };
}

function addressFields(id, state) {
    addrForms[id] = state;
    const select = (key) => field("", t(ADDRESS_LABELS[key]) + " *", `<select id="${id}_${key}" data-addr="${key}" required></select>`);
    return `
        <div class="address-fields" id="${id}">
            <div class="form-grid">${ADDRESS_LEVELS.map(select).join("")}</div>
            ${field("", t("addrDetail") + " *", `<input type="text" id="${id}_detail" required maxlength="100" autocomplete="off" value="${esc(state.detail)}">`)}
            <p class="address-note hidden" id="${id}_note"></p>
        </div>`;
}

// Gắn sự kiện rồi điền sẵn địa chỉ đã lưu (nếu có và khách chưa chọn gì)
function mountAddress(id, savedText = "") {
    const state = addrForms[id];
    ADDRESS_LEVELS.forEach((key, i) => {
        $(`#${id}_${key}`).addEventListener("change", e => {
            clearError(e.target);
            state.touched = true;
            state[key] = e.target.value;
            // Đổi cấp trên thì các cấp dưới không còn đúng nữa
            ADDRESS_LEVELS.slice(i + 1).forEach(k => { state[k] = ""; });
            fillAddress(id);
        });
    });
    $(`#${id}_detail`).addEventListener("input", e => {
        clearError(e.target);
        state.touched = true;
        state.detail = e.target.value;
    });
    fillAddress(id);
    if (!savedText) return;
    parseAddress(savedText).then(saved => {
        if (state.touched || addrForms[id] !== state) return;
        if (!saved) state.note = savedText;                                           // địa chỉ gõ tay kiểu cũ
        else if (!state.onlyCity || saved.city === state.onlyCity) Object.assign(state, saved);
        else return;                                                                  // địa chỉ ở thành phố khác với xe
        fillAddress(id);
    }).catch(() => { /* fillAddress đã báo lỗi tải danh sách */ });
}

async function fillAddress(id) {
    const state = addrForms[id];
    const el = (key) => $(`#${id}_${key}`);
    if (!el("city")) return;
    const put = (key, list, extra = "") => {
        const hint = t("addrPick", { what: t(ADDRESS_LABELS[key]) });
        el(key).innerHTML = `<option value="">${esc(hint)}</option>` + list.map(v => `<option value="${esc(v)}">${esc(v)}</option>`).join("") + extra;
        el(key).value = state[key];
        el(key).disabled = !list.length;
    };
    el("city").innerHTML = `<option value="">${esc(t("addrPick", { what: t("addrCity") }))}</option>` + Object.keys(ADDRESS_CITIES).map(name =>
        `<option value="${esc(name)}" ${state.onlyCity && name !== state.onlyCity ? "disabled" : ""}>${esc(city(name))}</option>`).join("");
    el("city").value = state.city;
    el("detail").value = state.detail;
    el("detail").placeholder = t(state.street === ADDRESS_OTHER ? "addrDetailOtherPh" : "addrDetailPh");
    el("note").textContent = state.note ? t("addrOld", { address: state.note }) : "";
    el("note").classList.toggle("hidden", !state.note);

    const cityName = state.city;
    let data = null;
    if (cityName) {
        ["district", "ward", "street"].forEach(key => {
            if (el(key).options.length) return;
            el(key).innerHTML = `<option value="">${esc(t("addrLoading"))}</option>`;
            el(key).disabled = true;
        });
        try {
            data = await loadAddressCity(cityName);
        } catch (_) {
            if (addrForms[id] === state && state.city === cityName) {
                state.city = "";
                showToast(t("addrLoadFail"), "error");
            }
        }
        // Trong lúc chờ tải, form đã đóng / vẽ lại hoặc khách đã đổi thành phố
        if (addrForms[id] !== state || !el("city") || (data && state.city !== cityName)) return;
        el("city").value = state.city;
    }
    const district = data?.districts.find(d => d.name === state.district);
    put("district", data ? data.districts.map(d => d.name) : []);
    put("ward", district ? district.wards : []);
    put("street", district ? district.streets : [], district ? `<option value="${ADDRESS_OTHER}">${esc(t("addrOtherStreet"))}</option>` : "");
}

function validateAddress(id, bad) {
    const state = addrForms[id];
    ADDRESS_LEVELS.forEach(key => {
        const el = $(`#${id}_${key}`);
        clearError(el);
        if (!state[key]) bad(el, t("addrPick", { what: t(ADDRESS_LABELS[key]) }));
    });
    const detail = $(`#${id}_detail`);
    clearError(detail);
    state.detail = detail.value = detail.value.replace(/\s+/g, " ").trim().normalize("NFC");
    if (!state.detail) bad(detail, t("errAddrDetail"));
    else if (!/[\p{L}\p{N}]/u.test(state.detail)) bad(detail, t("errAddrDetailChars"));
    else if (state.street === ADDRESS_OTHER && !/\p{L}{2,}/u.test(state.detail)) bad(detail, t("errAddrStreet"));
}

function addressValue(id) {
    const { city, district, ward, street, detail } = addrForms[id];
    return { city, district, ward, street, detail };
}

const cleanName = (v) => String(v ?? "").replace(/[^\p{L}\p{M}\s]/gu, "").replace(/\s{2,}/g, " ").replace(/^\s+/, "");
const cleanPhone = (v) => {
    const digits = String(v ?? "").replace(/\D/g, "").replace(/^84(?=\d{9})/, "0");
    return digits.slice(0, digits.startsWith("84") ? 11 : 10);
};

// Lọc ký tự không hợp lệ ngay khi gõ/dán và báo cho khách biết vì sao ký tự bị bỏ
function restrictInput(input, clean, errKey) {
    if (!input) return;
    const apply = (e) => {
        if (e?.isComposing) return; // đang gõ bằng bộ gõ tiếng Việt, chờ gõ xong
        const before = input.value;
        const after = clean(before);
        if (after !== before) {
            input.value = after;
            setError(input, t(errKey));
        } else {
            clearError(input);
        }
    };
    input.addEventListener("input", apply);
    input.addEventListener("compositionend", apply);
}

function validateBooking() {
    const name = $("#b_name"), phone = $("#b_phone"), email = $("#b_email");
    const start = $("#bookingStart"), end = $("#bookingEnd");
    [name, phone, email, start, end].forEach(clearError);
    let firstBad = null;
    const bad = (el, msg) => { setError(el, msg); firstBad = firstBad || el; };

    name.value = name.value.trim().normalize("NFC");
    // Email lấy từ tài khoản (ô chỉ đọc) nên không cần kiểm tra lại ở đây
    if (nameError(name.value)) bad(name, nameError(name.value));
    if (phoneError(phone.value)) bad(phone, phoneError(phone.value));
    if (!start.value) bad(start, t("errDateEmpty"));
    else if (start.value < todayStr()) bad(start, t("errPast"));
    else if (start.value > maxStartStr()) bad(start, t("errTooFar"));
    if (!end.value) bad(end, t("errDateEmpty"));
    else if (end.value <= start.value) bad(end, t("errDates"));
    else if (start.value && dateDiff(start.value, end.value) > 90) bad(end, t("errTooLong"));
    validateAddress("b_addr", bad);

    // Hình thức thanh toán: bắt buộc chọn 1 trong các nút
    const payBox = $("#bookingPayMethods");
    payBox.classList.remove("invalid", "shake");
    $(".pay-methods-error")?.remove();
    if (!$("#bookingPayMethod").value) {
        payBox.classList.add("invalid");
        void payBox.offsetWidth;
        payBox.classList.add("shake");
        const err = document.createElement("span");
        err.className = "field-error pay-methods-error";
        err.textContent = t("payMethodRequired");
        payBox.after(err);
        firstBad = firstBad || payBox.querySelector("[data-pay-method]");
    }

    firstBad?.focus();
    return !firstBad;
}

async function submitBooking(event) {
    event.preventDefault();
    if (!validateBooking()) return;
    const btn = $("#b_submitBtn");
    btn.classList.add("loading");
    btn.disabled = true;
    // Không gửi email: server lấy email từ tài khoản đang đăng nhập
    const data = {
        customerName: $("#b_name").value.trim(),
        customerPhone: $("#b_phone").value.trim(),
        carId: Number($("#bookingCarId").value),
        startDate: $("#bookingStart").value,
        endDate: $("#bookingEnd").value,
        deliveryAddress: addressValue("b_addr"),
        paymentMethod: $("#bookingPayMethod").value
    };
    try {
        const booking = await API.createBooking(data);
        // Server đã lưu địa chỉ vào tài khoản: cập nhật bản đang giữ trên trình duyệt cho khớp
        saveAuth({ token: auth.token, customer: { ...auth.customer, address: booking.deliveryAddress } });
        store(CONTACT_KEY, JSON.stringify({ name: data.customerName, phone: data.customerPhone, email: auth.customer.email }));
        showBookingSuccess(booking);
        showToast(t("bookedToast", { id: String(booking.id).slice(-5) }), "success");
        loadCars(true);
    } catch (err) {
        showToast(err.message, "error");
        if (err.status === 401) {   // hết phiên giữa chừng: đăng nhập lại rồi mở lại đúng xe này
            pendingBookingCarId = data.carId;
            closeModal("bookingModal");
            setTimeout(() => openAuth("login", true), 220);
            return;
        }
        btn.classList.remove("loading");
        btn.disabled = false;
    }
}

function showBookingSuccess(b) {
    bookingCarId = null;
    $("#bookingContent").innerHTML = `
    <div class="success-view">
        <div class="success-check">${icon("check")}</div>
        <h2>${esc(t("successTitle"))}</h2>
        <p>${t("successDesc", { id: esc(String(b.id).slice(-5)), phone: esc(b.customerPhone) })}</p>
        <div class="booking-summary success-details">
            <div class="summary-row"><span>${esc(t("car"))}</span><strong>${esc(b.carName)}</strong></div>
            <div class="summary-row"><span>${esc(t("dates"))}</span><span>${esc(fmtDate(b.startDate))} → ${esc(fmtDate(b.endDate))}</span></div>
            ${b.deliveryAddress ? `<div class="summary-row"><span>${esc(t("addressLabel"))}</span><span class="summary-address">${esc(b.deliveryAddress)}</span></div>` : ""}
            ${b.paymentMethod ? `<div class="summary-row"><span>${esc(t("payLabel"))}</span><span>${esc(payMethod(b.paymentMethod))}</span></div>` : ""}
            <div class="summary-row total"><span>${esc(t("total"))}</span><strong>${esc(money(b.total))}</strong></div>
        </div>
        <div class="success-actions">
            <button class="btn btn-light btn-large" id="successLookup">${icon("file")} ${esc(t("trackBooking"))}</button>
            <button class="btn btn-primary btn-large" id="successDone">${esc(t("done"))}</button>
        </div>
    </div>`;
    $("#successDone").onclick = () => closeModal("bookingModal");
    $("#successLookup").onclick = () => {
        closeModal("bookingModal");
        setTimeout(() => openAccount(), 220);
    };
}

/* ================== Tra cứu đơn ================== */

function statusLabel(status) {
    return ["pending", "confirmed", "cancelled"].includes(status) ? t(status) : status;
}

function statusClass(status) {
    return ["confirmed", "cancelled"].includes(status) ? status : "pending";
}

/* Hạng thành viên: giống CUSTOMER_TIERS trong api/_helpers.php (cao nhất là trên 1 tỷ) */
const TIERS = [
    { code: "diamond", min: 1000000000, strict: true },
    { code: "platinum", min: 500000000 },
    { code: "gold", min: 200000000 },
    { code: "silver", min: 50000000 },
    { code: "bronze", min: 0 }
];

function tierIndex(code) {
    const i = TIERS.findIndex(x => x.code === code);
    return i < 0 ? TIERS.length - 1 : i;
}

function tierMinLabel(tier) {
    if (tier.min === 0) return t("tierFrom0");
    return (tier.strict ? t("tierOver") : t("tierFrom")) + " " + shortMoney(tier.min);
}

function shortMoney(v) {
    if (v >= 1e9) return (v / 1e9).toLocaleString(locale(), { maximumFractionDigits: 1 }) + (lang === "en" ? "B ₫" : " tỷ");
    if (v >= 1e6) return (v / 1e6).toLocaleString(locale(), { maximumFractionDigits: 0 }) + (lang === "en" ? "M ₫" : " triệu");
    return money(v);
}

function renderMemberCard(m) {
    if (!m) return "";
    const idx = tierIndex(m.tier);
    const current = TIERS[idx];
    const next = idx > 0 ? TIERS[idx - 1] : null;
    let progress = 100, nextText = t("tierTop");
    if (next) {
        const target = next.strict ? next.min + 1 : next.min;
        const span = target - current.min;
        progress = Math.max(4, Math.min(100, Math.round(((m.totalSpent - current.min) / span) * 100)));
        nextText = t("tierNeed", { amount: money(Math.max(0, target - m.totalSpent)), tier: t("tier_" + next.code) });
    }
    return `
        <div class="member-card tier-${esc(current.code)}">
            <div class="member-top">
                <div>
                    <small>${esc(t("memberHello"))}</small>
                    <strong>${esc(m.name)}</strong>
                </div>
                <span class="member-badge">${icon("star")} ${esc(t("tier_" + current.code))}</span>
            </div>
            <div class="member-stats">
                <div><small>${esc(t("memberSpent"))}</small><strong>${esc(money(m.totalSpent))}</strong></div>
                <div><small>${esc(t("memberRank"))}</small><strong>#${Number(m.rank)}<em> / ${Number(m.totalCustomers)}</em></strong></div>
                <div><small>${esc(t("memberBookings"))}</small><strong>${Number(m.totalBookings)}</strong></div>
            </div>
            <div class="member-progress"><span style="width:${progress}%"></span></div>
            <p class="member-next">${esc(nextText)}</p>
            <ol class="tier-ladder">${[...TIERS].reverse().map(tier => `
                <li class="${tier.code === current.code ? "current" : ""} ${tierIndex(tier.code) > idx ? "passed" : ""}">
                    <span class="tier-dot tier-${tier.code}"></span>
                    <b>${esc(t("tier_" + tier.code))}</b>
                    <small>${esc(tierMinLabel(tier))}</small>
                </li>`).join("")}
            </ol>
            <p class="member-note">${esc(t("memberNote"))}</p>
        </div>`;
}

// Danh sách đơn, dùng chung cho popup tra cứu và popup tài khoản
function bookingRows(list) {
    return list.map((b, i) => `
        <div class="booking-row" style="animation-delay:${i * 60}ms">
            <div class="booking-row-top">
                <strong>#${esc(String(b.id).slice(-5))} · ${esc(b.carName)}</strong>
                <span class="status ${statusClass(b.status)}">${esc(statusLabel(b.status))}</span>
            </div>
            <small>${icon("calendar")} ${esc(fmtDate(b.startDate))} → ${esc(fmtDate(b.endDate))}</small>
            <small>${icon("pin")} ${esc(!b.deliveryAddress ? city(b.location) : b.deliveryAddress.endsWith(b.location) ? b.deliveryAddress : `${b.deliveryAddress} · ${city(b.location)}`)}</small>
            ${b.payment ? `<small class="pay-line pay-${esc(b.payment.status)}">${icon("tag")} ${esc(t("payLabel"))}: ${esc(b.payment.method ? payMethod(b.payment.method) : t("payMethodTbd"))} · <b>${esc(t("pay_" + b.payment.status))}</b></small>`
                : (b.status === "pending" && b.paymentMethod ? `<small class="pay-line pay-pending">${icon("tag")} ${esc(t("payLabel"))}: ${esc(payMethod(b.paymentMethod))} · <b>${esc(t("pay_pending"))}</b></small>` : "")}
            <div class="booking-row-total"><span>${esc(t("total"))}</span><strong>${esc(money(b.total))}</strong></div>
            ${b.status === "pending" ? `<button type="button" class="link-btn booking-cancel" data-cancel-booking="${Number(b.id)}">${esc(t("cancelBooking"))}</button>` : ""}
        </div>`).join("");
}

// Bấm lần đầu để hỏi lại, bấm lần nữa mới hủy
async function cancelMyBooking(btn) {
    if (!btn.dataset.sure) {
        btn.dataset.sure = "1";
        btn.textContent = t("cancelBookingSure");
        setTimeout(() => { if (btn.isConnected && !btn.disabled) { delete btn.dataset.sure; btn.textContent = t("cancelBooking"); } }, 4000);
        return;
    }
    btn.disabled = true;
    try {
        await API.cancelBooking(btn.dataset.cancelBooking);
        showToast(t("cancelBookingDone"), "success");
        loadCars(true);
    } catch (err) {
        showToast(err.message, "error");
    }
    loadMyBookings();
}

/* ================== Tài khoản khách hàng ================== */

let auth = null;          // { token, customer } khi đã đăng nhập, null khi chưa
let authTab = "login";    // tab đang mở trong popup: "login" | "register"
let lastAccount = null;   // đơn + hạng thành viên của tài khoản đang đăng nhập

// Tên gọi ngắn: tiếng Việt gọi theo tên (từ cuối), tiếng Anh theo first name (từ đầu)
function displayName(name) {
    const parts = String(name || "").trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return "?";
    return lang === "en" ? parts[0] : parts[parts.length - 1];
}

function loadAuth() {
    const token = store(AUTH_TOKEN_KEY);
    if (!token) return null;
    try {
        const customer = JSON.parse(store(AUTH_USER_KEY) || "null");
        return customer?.email ? { token, customer } : null;
    } catch (_) { return null; }
}

function saveAuth(session) {
    auth = session;
    if (session) {
        store(AUTH_TOKEN_KEY, session.token);
        store(AUTH_USER_KEY, JSON.stringify(session.customer));
        const c = session.customer;
        store(CONTACT_KEY, JSON.stringify({ name: c.name, phone: c.phone, email: c.email }));
    } else {
        store(AUTH_TOKEN_KEY, null);
        store(AUTH_USER_KEY, null);
        lastAccount = null;
    }
    renderAuthUI();
}

function renderAuthUI() {
    const label = auth ? t("accountHi", { name: displayName(auth.customer.name) }) : t("authLogin");
    const btn = $("#authBtn");
    if (btn) {
        $("#authBtnLabel").textContent = auth ? displayName(auth.customer.name) : t("authLogin");
        btn.setAttribute("aria-label", label);
        btn.title = label;
        btn.classList.toggle("signed-in", !!auth);
    }
    const mobile = $("#mobileAuthLabel");
    if (mobile) mobile.textContent = label;
}

// keepPending: đăng nhập để đặt tiếp xe vừa chọn. Mở từ chỗ khác thì bỏ xe đã chọn dở trước đó
function openAuth(tab = "login", keepPending = false) {
    if (!keepPending) pendingBookingCarId = null;
    setMenu(false);
    authTab = tab;
    renderAuth();
    openModal("authModal");
}

function renderAuth(keepValues = false) {
    const isLogin = authTab === "login";
    const prev = keepValues && $("#authForm") ? {
        name: $("#a_name")?.value ?? "", phone: $("#a_phone")?.value ?? "",
        email: $("#a_email").value, password: $("#a_password").value
    } : null;
    const saved = getContact();

    $("#authContent").innerHTML = `
    <div class="modal-logo">
        <span class="modal-icon">${icon("user")}</span>
        <h2>${esc(isLogin ? t("authLoginTitle") : t("authRegisterTitle"))}</h2>
        <p>${esc(isLogin ? t("authLoginDesc") : t("authRegisterDesc"))}</p>
    </div>
    <div class="auth-tabs" role="tablist">
        <button type="button" class="auth-tab ${isLogin ? "active" : ""}" data-auth-tab="login" role="tab" aria-selected="${isLogin}">${esc(t("authLogin"))}</button>
        <button type="button" class="auth-tab ${isLogin ? "" : "active"}" data-auth-tab="register" role="tab" aria-selected="${!isLogin}">${esc(t("authRegister"))}</button>
    </div>
    <form id="authForm" novalidate>
        ${isLogin ? "" : `<div class="form-grid">
            ${field("a_name", t("fullName") + " *", `<input type="text" id="a_name" required autocomplete="name" maxlength="100" placeholder="${esc(t("namePh"))}" value="${esc(cleanName(prev?.name || saved.name || ""))}">`)}
            ${field("a_phone", t("phone") + " *", `<input type="tel" id="a_phone" required autocomplete="tel" inputmode="numeric" maxlength="${PHONE_MAX}" placeholder="0912345678" value="${esc(cleanPhone(prev?.phone || saved.phone || ""))}">`)}
        </div>`}
        ${field("a_email", "Email *", `<input type="email" id="a_email" required maxlength="150" autocomplete="email" inputmode="email" placeholder="ten@gmail.com" value="${esc(prev?.email || saved.email || "")}">`)}
        ${field("a_password", t("authPassword") + " *", `<input type="password" id="a_password" required autocomplete="${isLogin ? "current-password" : "new-password"}" placeholder="${esc(t("authPasswordPh"))}" value="${esc(prev?.password || "")}">`)}
        ${isLogin ? `<p class="auth-forgot"><button type="button" class="link-btn" id="forgotPwdBtn">${esc(t("authForgot"))}</button></p>
        <div class="inline-message hidden" id="authForgotNote">${icon("headset")} <span>${esc(t("authForgotHelp"))}</span></div>` : ""}
        <button class="btn btn-primary full btn-large" type="submit" id="a_submit">${esc(isLogin ? t("authLogin") : t("authRegister"))} ${icon("arrow")}</button>
    </form>
    <p class="form-note">${icon("shield")}<span>${esc(t("authNoVerify"))}</span></p>`;

    $$("#authContent [data-auth-tab]").forEach(tab => {
        tab.onclick = () => { authTab = tab.dataset.authTab; renderAuth(true); };
    });
    $$("#authForm input:not(#a_name):not(#a_phone)").forEach(inp => inp.addEventListener("input", () => clearError(inp)));
    restrictInput($("#a_name"), cleanName, "errNameChars");
    restrictInput($("#a_phone"), cleanPhone, "errPhoneChars");
    $("#authForm").addEventListener("submit", submitAuth);
    // Quên mật khẩu: hosting miễn phí không gửi được email nên hướng dẫn khách gọi hotline,
    // admin sẽ đặt lại mật khẩu trong trang quản trị.
    if ($("#forgotPwdBtn")) {
        $("#forgotPwdBtn").onclick = () => {
            $("#authForgotNote").classList.remove("hidden");
            $("#forgotPwdBtn").closest(".auth-forgot").classList.add("hidden");
        };
    }
    // Đưa con trỏ vào ô đầu tiên. Mốc trễ phải lớn hơn 60ms của openModal để không bị ghi đè.
    setTimeout(() => $(isLogin ? "#a_email" : "#a_name")?.focus({ preventScroll: true }), 100);
}

function validateAuth(isLogin) {
    const email = $("#a_email"), password = $("#a_password");
    const name = $("#a_name"), phone = $("#a_phone");
    [email, password, name, phone].forEach(el => el && clearError(el));
    let firstBad = null;
    const bad = (el, msg) => { setError(el, msg); firstBad = firstBad || el; };

    if (!isLogin) {
        name.value = name.value.trim().normalize("NFC");
        if (nameError(name.value)) bad(name, nameError(name.value));
        if (phoneError(phone.value)) bad(phone, phoneError(phone.value));
    }
    email.value = email.value.trim();
    if (emailError(email.value)) bad(email, emailError(email.value));
    // Đăng nhập chỉ cần có mật khẩu, quy tắc độ dài chỉ áp dụng khi đặt mật khẩu mới
    const pwdErr = isLogin ? (password.value ? "" : t("errPasswordEmpty")) : newPasswordError(password.value);
    if (pwdErr) bad(password, pwdErr);

    firstBad?.focus();
    return !firstBad;
}

async function submitAuth(event) {
    event.preventDefault();
    const isLogin = authTab === "login";
    if (!validateAuth(isLogin)) return;
    const btn = $("#a_submit");
    btn.classList.add("loading");
    btn.disabled = true;
    const email = $("#a_email").value.trim();
    const password = $("#a_password").value;
    try {
        const session = isLogin
            ? await API.signIn({ email, password })
            : await API.register({
                name: $("#a_name").value.trim(),
                phone: $("#a_phone").value.trim(),
                email, password
            });
        saveAuth(session);
        closeModal("authModal");
        showToast(t(isLogin ? "authLoggedIn" : "authRegistered", { name: displayName(session.customer.name) }), "success");
        // Khách bấm "Đặt xe" lúc chưa đăng nhập -> mở lại đúng form đặt xe đó
        if (pendingBookingCarId != null) {
            const carId = pendingBookingCarId;
            pendingBookingCarId = null;
            setTimeout(() => openBooking(carId), 240);
        } else {
            refreshBookingAfterAuth();
        }
    } catch (err) {
        showServerError(err, { "Email này đã được đăng ký": "#a_email", "Email hoặc mật khẩu không đúng": "#a_password" });
    } finally {
        btn.classList.remove("loading");
        btn.disabled = false;
    }
}

// Đăng nhập ngay khi đang mở form đặt xe: điền lại thông tin liên hệ, giữ nguyên ngày đã chọn
function refreshBookingAfterAuth() {
    if ($("#bookingModal").classList.contains("hidden") || bookingCarId == null || !$("#bookingForm")) return;
    openBooking(bookingCarId, false, {
        start: $("#bookingStart").value,
        end: $("#bookingEnd").value
    });
}

function logout() {
    saveAuth(null);
    closeModal("accountModal");
    showToast(t("authLoggedOut"));
}

async function openAccount() {
    setMenu(false);
    if (!auth) { openAuth("login"); return; }
    lastAccount = null;
    addressEditing = false;
    pwdEditing = false;
    renderAccount();
    openModal("accountModal");
    loadMyBookings();
}

async function loadMyBookings() {
    try {
        lastAccount = await API.myBookings();
    } catch (err) {
        if (!auth) {   // phiên cũ hết hiệu lực
            closeModal("accountModal");
            showToast(err.message, "error");
            setTimeout(() => openAuth("login"), 220);
            return;
        }
        lastAccount = { bookings: [], member: null, error: err.message };
    }
    if (auth) renderAccount();
}

let addressEditing = false;   // đang mở form sửa địa chỉ trong popup tài khoản

function renderAddressBox() {
    const saved = auth.customer.address || "";
    if (!addressEditing) return `
        <div class="address-text">${icon("pin")}<div><small>${esc(t("addressLabel"))}</small>
            <span class="${saved ? "" : "muted"}">${esc(saved || t("addressNone"))}</span></div></div>
        <button type="button" class="link-btn" id="addressEditBtn">${esc(saved ? t("addressEdit") : t("addressAdd"))}</button>`;
    return `
        <form id="addressForm" novalidate>
            <p class="form-section-title">${esc(t("addressLabel"))}</p>
            ${addressFields("acc_addr", addrForms.acc_addr)}
            <p class="address-note">${esc(t("addressEditNote"))}</p>
            <div class="address-actions">
                ${saved ? `<button type="button" class="btn btn-ghost address-remove" id="addressRemoveBtn">${esc(t("addressRemove"))}</button>` : ""}
                <button type="button" class="btn btn-light" id="addressCancelBtn">${esc(t("addressCancel"))}</button>
                <button type="submit" class="btn btn-primary" id="addressSaveBtn">${esc(t("addressSave"))}</button>
            </div>
        </form>`;
}

function bindAddressBox() {
    const redraw = () => { $("#addressBox").innerHTML = renderAddressBox(); bindAddressBox(); };
    if (!addressEditing) {
        $("#addressEditBtn").onclick = () => {
            addressEditing = true;
            addrForms.acc_addr = newAddress();
            redraw();
            $("#acc_addr_city").focus();
        };
        return;
    }
    mountAddress("acc_addr", auth.customer.address);
    const save = async (address, btn) => {
        btn.classList.add("loading");
        btn.disabled = true;
        try {
            const customer = await API.saveAddress(address);
            saveAuth({ token: auth.token, customer });
            addressEditing = false;
            if ($("#addressBox")) redraw();
            showToast(t(address ? "addressSaved" : "addressRemoved"), "success");
        } catch (e) {
            showToast(e.message, "error");
            btn.classList.remove("loading");
            btn.disabled = false;
        }
    };
    $("#addressCancelBtn").onclick = () => { addressEditing = false; redraw(); $("#addressEditBtn").focus(); };
    if ($("#addressRemoveBtn")) $("#addressRemoveBtn").onclick = e => save(null, e.currentTarget);
    $("#addressForm").addEventListener("submit", (event) => {
        event.preventDefault();
        let firstBad = null;
        validateAddress("acc_addr", (el, msg) => { setError(el, msg); firstBad = firstBad || el; });
        if (firstBad) { firstBad.focus(); return; }
        save(addressValue("acc_addr"), $("#addressSaveBtn"));
    });
}

/* ---------- Khách tự đổi mật khẩu ---------- */

let pwdEditing = false;

function renderPwdBox() {
    if (!pwdEditing) return `
        <div class="address-text">${icon("shield")}<div><small>${esc(t("pwdLabel"))}</small>
            <span class="muted">${esc(t("pwdHint"))}</span></div></div>
        <button type="button" class="link-btn" id="pwdEditBtn">${esc(t("pwdChange"))}</button>`;
    const input = (id, label, auto) => field(id, t(label) + " *", `<input type="password" id="${id}" required autocomplete="${auto}">`);
    return `
        <form id="pwdForm" novalidate>
            <p class="form-section-title">${esc(t("pwdChange"))}</p>
            <input type="text" class="hidden" autocomplete="username" value="${esc(auth.customer.email)}" tabindex="-1" aria-hidden="true">
            ${input("p_old", "pwdOld", "current-password")}
            ${input("p_new", "pwdNew", "new-password")}
            ${input("p_again", "pwdAgain", "new-password")}
            <div class="address-actions">
                <button type="button" class="btn btn-light" id="pwdCancelBtn">${esc(t("addressCancel"))}</button>
                <button type="submit" class="btn btn-primary" id="pwdSaveBtn">${esc(t("pwdChange"))}</button>
            </div>
        </form>`;
}

function bindPwdBox() {
    const redraw = (editing) => { pwdEditing = editing; $("#pwdBox").innerHTML = renderPwdBox(); bindPwdBox(); };
    if (!pwdEditing) {
        $("#pwdEditBtn").onclick = () => { redraw(true); $("#p_old").focus(); };
        return;
    }
    const old = $("#p_old"), next = $("#p_new"), again = $("#p_again");
    [old, next, again].forEach(el => { el.oninput = () => clearError(el); });
    $("#pwdCancelBtn").onclick = () => { redraw(false); $("#pwdEditBtn").focus(); };
    $("#pwdForm").onsubmit = async (event) => {
        event.preventDefault();
        [old, next, again].forEach(clearError);
        let firstBad = null;
        const bad = (el, msg) => { setError(el, msg); firstBad = firstBad || el; };
        if (!old.value) bad(old, t("pwdNeedOld"));
        if (newPasswordError(next.value)) bad(next, newPasswordError(next.value));
        else if (next.value === old.value) bad(next, t("pwdSame"));
        else if (again.value !== next.value) bad(again, t("pwdMismatch"));
        if (firstBad) { firstBad.focus(); return; }
        const btn = $("#pwdSaveBtn");
        btn.classList.add("loading");
        btn.disabled = true;
        try {
            // Các phiên khác bị đăng xuất; phiên này nhận token mới
            const { token, customer } = await API.changePassword(old.value, next.value);
            saveAuth({ token, customer });
            if ($("#pwdBox")) redraw(false);
            showToast(t("pwdChanged"), "success");
        } catch (e) {
            showServerError(e, { "Mật khẩu hiện tại không đúng": "#p_old" });
            btn.classList.remove("loading");
            btn.disabled = false;
        }
    };
}

function renderAccount() {
    if (!auth) return;
    const pwdTyping = pwdEditing ? $("#pwdBox") : null;   // danh sách đơn tải xong sẽ vẽ lại popup: giữ ô mật khẩu đang gõ
    // Danh sách đơn tải xong sẽ vẽ lại popup: địa chỉ khách đang chọn dở nằm trong addrForms nên không bị mất
    const c = auth.customer;
    const data = lastAccount;
    const list = data?.bookings || [];
    let body;
    if (!data) body = `<div class="inline-message">${icon("clock")} ${esc(t("accountLoading"))}</div>`;
    else if (data.error) body = `<div class="inline-message error">${icon("alert")} ${esc(data.error)}</div>`;
    else if (!list.length) body = `<div class="inline-message">${icon("alert")} ${esc(t("accountNoBooking"))}</div>`;
    else body = renderMemberCard(data.member)
        + `<p class="form-section-title">${esc(t("lookupFound", { n: list.length }))}</p>`
        + bookingRows(list);

    $("#accountContent").innerHTML = `
    <div class="account-head">
        <span class="account-avatar">${esc(displayName(c.name).slice(0, 1).toUpperCase())}</span>
        <div class="account-id">
            <h2>${esc(t("accountHi", { name: displayName(c.name) }))}</h2>
            <p>${icon("mail")} ${esc(c.email)}</p>
            <p>${icon("phone")} ${esc(c.phone)}</p>
        </div>
    </div>
    <div class="address-box" id="addressBox">${renderAddressBox()}</div>
    <div class="address-box" id="pwdBox">${renderPwdBox()}</div>
    <div class="lookup-results">${body}</div>
    <div class="account-actions">
        <button class="btn btn-light" id="logoutBtn">${esc(t("authLogout"))}</button>
        <button class="btn btn-primary" id="accountBookBtn">${icon("car")} ${esc(t("accountBookNow"))}</button>
    </div>`;
    bindAddressBox();
    if (pwdTyping) $("#pwdBox").replaceWith(pwdTyping);
    else bindPwdBox();
    $("#logoutBtn").onclick = logout;
    $("#accountBookBtn").onclick = () => { closeModal("accountModal"); jumpToCars(); };
}

async function initAuth() {
    auth = loadAuth();
    renderAuthUI();
    if (!auth) return;
    try {
        // Lấy lại tên/hạng mới nhất và kiểm tra token còn hạn (token sống 7 ngày)
        saveAuth({ token: auth.token, customer: await API.me(auth.token) });
    } catch (err) {
        // Chỉ đăng xuất khi token thật sự không dùng được, không đăng xuất vì mất mạng
        if (err.status === 401 || err.status === 403) saveAuth(null);
    }
}

/* ================== Điều hướng & hiệu ứng ================== */

function setMenu(open) {
    document.body.classList.toggle("menu-open", open);
    const btn = $("#menuToggle");
    btn.setAttribute("aria-expanded", String(open));
    btn.setAttribute("aria-label", open ? t("closeMenu") : t("openMenu"));
}

function initNavigation() {
    const navbar = $("#navbar");
    const backTop = $("#backToTop");
    const progress = $("#scrollProgress");
    const onScroll = () => {
        const y = window.scrollY;
        navbar.classList.toggle("scrolled", y > 8);
        backTop.classList.toggle("show", y > 600);
        const max = document.documentElement.scrollHeight - window.innerHeight;
        progress.style.transform = `scaleX(${max > 0 ? Math.min(1, y / max) : 0})`;
    };
    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();

    backTop.onclick = () => window.scrollTo({ top: 0, behavior: "smooth" });
    $("#menuToggle").onclick = () => setMenu(!document.body.classList.contains("menu-open"));
    $$("#navLinks a").forEach(a => a.addEventListener("click", () => setMenu(false)));
    document.addEventListener("click", e => {
        if (document.body.classList.contains("menu-open") && !e.target.closest(".navbar")) setMenu(false);
    });

    // Đánh dấu mục menu tương ứng với phần đang xem
    const links = $$("#navLinks > a");
    const sections = links.map(a => $(a.getAttribute("href"))).filter(Boolean);
    if ("IntersectionObserver" in window) {
        const spy = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (!entry.isIntersecting) return;
                links.forEach(a => a.classList.toggle("active", a.getAttribute("href") === "#" + entry.target.id));
            });
        }, { rootMargin: "-45% 0px -50% 0px" });
        sections.forEach(s => spy.observe(s));
    }
}

// Vệt sáng chạy theo con trỏ trên các thẻ (chỉ trên thiết bị có chuột)
function initSpotlight() {
    if (!matchMedia("(hover: hover)").matches) return;
    document.addEventListener("pointermove", e => {
        const card = e.target.closest?.(".car-card, .feature-card, .step, .city-card");
        if (!card) return;
        const r = card.getBoundingClientRect();
        card.style.setProperty("--mx", `${e.clientX - r.left}px`);
        card.style.setProperty("--my", `${e.clientY - r.top}px`);
    }, { passive: true });
}

// Dải thông báo "dự án học tập" luôn dính ở đầu trang, không tắt được.
// Chiều cao của dải được đưa vào biến --demo-h để thanh menu và các vị trí cố định nằm ngay bên dưới.
function initDemoBar() {
    const bar = $("#demoBar");
    if (!bar) return;
    const sync = () => document.documentElement.style.setProperty("--demo-h", `${bar.offsetHeight}px`);
    sync();
    if ("ResizeObserver" in window) new ResizeObserver(sync).observe(bar);
    else window.addEventListener("resize", sync);
}

function initHeroCar() {
    $("#heroCar").innerHTML = CarArt.svg({ type: "Sedan", color: "purple", name: "GoDrive" }, { spin: true, road: true, className: "hero-svg" });
}

function initReveal() {
    const items = $$(".reveal");
    if (!("IntersectionObserver" in window)) {
        items.forEach(el => el.classList.add("in"));
        return;
    }
    const io = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add("in");
                io.unobserve(entry.target);
            }
        });
    }, { threshold: .12, rootMargin: "0px 0px -40px 0px" });
    items.forEach(el => io.observe(el));
}

/* ================== Khởi tạo ================== */

function bindEvents() {
    $("#searchForm").addEventListener("submit", () => {
        if ($("#endDate").value <= $("#startDate").value) {
            showToast(t("datesInvalidToast"), "error");
            return;
        }
        renderCars();
        $("#cars").scrollIntoView({ behavior: "smooth" });
    });
    // Đổi ngày thì cập nhật luôn tiền tạm tính trên từng thẻ xe
    const onDates = () => { syncDateInputs(); loadCars(true); };
    $("#startDate").addEventListener("change", onDates);
    $("#endDate").addEventListener("change", onDates);
    $("#locationFilter").onchange = renderCars;
    $("#sortCars").onchange = renderCars;

    $$(".filter-chip").forEach(button => {
        button.onclick = () => {
            $$(".filter-chip").forEach(item => {
                item.classList.toggle("active", item === button);
                item.setAttribute("aria-selected", String(item === button));
            });
            activeFilter = button.dataset.filter;
            renderCars();
        };
    });

    $("#brandChips").addEventListener("click", e => {
        const btn = e.target.closest("[data-brand]");
        if (!btn) return;
        activeBrand = btn.dataset.brand;
        renderCars();
    });

    $("#resetFilters").onclick = () => {
        activeFilter = "all";
        activeBrand = "all";
        $("#locationFilter").value = "";
        $$(".filter-chip").forEach(c => {
            c.classList.toggle("active", c.dataset.filter === "all");
            c.setAttribute("aria-selected", String(c.dataset.filter === "all"));
        });
        renderCars();
    };

    $("#carGrid").addEventListener("click", e => {
        const btn = e.target.closest("[data-book]");
        if (btn) openBooking(Number(btn.dataset.book));
    });

    // Mở popup chi tiết xe (thẻ xe, xe tương tự)
    document.addEventListener("click", e => {
        const btn = e.target.closest("[data-detail]");
        if (!btn) return;
        const keep = !$("#carModal").classList.contains("hidden");
        openCarDetail(Number(btn.dataset.detail), keep);
    });
    $("#carDetail").addEventListener("click", e => {
        const btn = e.target.closest("[data-book]");
        if (!btn) return;
        closeModal("carModal");
        openBooking(Number(btn.dataset.book));
    });

    $("#accountContent").addEventListener("click", e => {
        const btn = e.target.closest("[data-cancel-booking]");
        if (btn) cancelMyBooking(btn);
    });

    $("#cityGrid").addEventListener("click", e => {
        const card = e.target.closest("[data-city]");
        if (!card) return;
        $("#locationFilter").value = card.dataset.city;
        renderCars();
        jumpToCars();
    });
    $("#brandMarquee").addEventListener("click", e => {
        const btn = e.target.closest("[data-brand-jump]");
        if (!btn) return;
        activeBrand = btn.dataset.brandJump;
        renderCars();
        jumpToCars();
    });

    $$("[data-close]").forEach(button => {
        button.onclick = () => closeModal(button.dataset.close);
    });
    $$(".modal").forEach(modal => {
        modal.addEventListener("mousedown", e => {
            if (e.target === modal && modal.id !== "disclaimerModal") closeModal(modal.id);
        });
    });
    document.addEventListener("keydown", e => {
        if (e.key === "Escape") {
            closeAllModals();
            setMenu(false);
        }
    });

    // Cùng một nút: chưa đăng nhập thì mở popup đăng nhập, đã đăng nhập thì mở trang tài khoản
    const onAuthClick = () => (auth ? openAccount() : openAuth("login"));
    $("#authBtn").onclick = onAuthClick;
    $("#mobileAuthBtn").onclick = onAuthClick;

    // "Đơn của tôi" nằm trong tài khoản; chưa đăng nhập thì openAccount tự mở popup đăng nhập
    $("#lookupBtn").onclick = () => openAccount();
    $("#helpBtn").onclick = openHelp;
    $("#footerHelpBtn").onclick = e => { e.preventDefault(); openHelp(); };
    document.addEventListener("click", e => {
        const btn = e.target.closest("[data-hard-refresh]");
        if (!btn) return;
        e.preventDefault();
        btn.classList.add("spinning");
        showToast(t("refreshing"));
        hardRefresh();
    });
    $$("[data-open-lookup]").forEach(b => b.onclick = () => { setMenu(false); openAccount(); });
    $("#footerLookupBtn").onclick = e => { e.preventDefault(); openAccount(); };

    $("#langToggle").onclick = () => setLang(lang === "en" ? "vi" : "en");
    $("#themeToggle").onclick = () => {
        const next = currentTheme() === "dark" ? "light" : "dark";
        setTheme(next);
        showToast(next === "dark" ? t("themeDark") : t("themeLight"));
    };
    // Theo chế độ của hệ điều hành nếu người dùng chưa tự chọn
    window.matchMedia?.("(prefers-color-scheme: dark)").addEventListener?.("change", e => {
        if (!store(THEME_KEY)) setTheme(e.matches ? "dark" : "light", false);
    });
}

/* ================== Phiên bản & làm mới bộ nhớ đệm ================== */

const APP_VERSION = $('meta[name="app-version"]')?.content || "";

async function fetchServerVersion() {
    try {
        const res = await fetch(`/version.json?t=${Date.now()}`, { cache: "no-store" });
        if (!res.ok) return null;
        const data = await res.json();
        return typeof data.version === "string" ? data.version : null;
    } catch (_) {
        return null;
    }
}

// Xóa bộ nhớ đệm của trang rồi tải lại, dùng khi vừa upload bản mới lên hosting
async function hardRefresh() {
    try {
        if ("caches" in window) for (const key of await caches.keys()) await caches.delete(key);
    } catch (_) { }
    try {
        (await navigator.serviceWorker?.getRegistrations?.())?.forEach(r => r.unregister());
    } catch (_) { }
    const urls = new Set(["/", "/index.html", "/admin", "/admin.html", "/css/style.css", "/css/admin.css", "/js/app.js", "/js/admin.js",
        ...$$('link[rel="stylesheet"][href^="/"], script[src^="/"]').map(el => el.getAttribute("href") || el.getAttribute("src"))]);
    await Promise.allSettled([...urls].map(u => fetch(u, { cache: "reload", credentials: "same-origin" })));
    const url = new URL(location.href);
    url.searchParams.set("_r", Date.now().toString(36));
    location.replace(url.toString());
}

function stripRefreshParam() {
    const url = new URL(location.href);
    if (!url.searchParams.has("_r")) return;
    url.searchParams.delete("_r");
    history.replaceState(null, "", url.pathname + url.search + url.hash);
}

// Nếu server đã có bản mới mà trình duyệt vẫn giữ bản cũ thì tự tải lại một lần
async function checkForUpdate() {
    const server = await fetchServerVersion();
    if (!server || !APP_VERSION || server === APP_VERSION) return;
    const key = "godrive_reloaded_for";
    let done = null;
    try { done = sessionStorage.getItem(key); } catch (_) { }
    if (done === server) return;
    try { sessionStorage.setItem(key, server); } catch (_) { }
    hardRefresh();
}

/* ================== Hướng dẫn ================== */

function renderHelp() {
    const steps = [["h1t", "h1d"], ["h2t", "h2d"], ["h3t", "h3d"], ["h4t", "h4d"]];
    $("#helpContent").innerHTML = `
        <div class="modal-logo">
            <span class="modal-icon">${icon("help")}</span>
            <h2 id="helpTitle">${esc(t("helpTitle"))}</h2>
            <p>${esc(t("helpSub"))}</p>
        </div>
        <ol class="help-steps">${steps.map(([title, desc], i) => `
            <li><span class="help-num">${i + 1}</span><div><strong>${esc(t(title))}</strong><p>${esc(t(desc))}</p></div></li>`).join("")}
        </ol>
        <div class="help-tips">
            <p>${icon("globe")}<span>${esc(t("tipLang"))}</span></p>
            <p>${icon("refresh")}<span>${esc(t("tipRefresh"))} <button type="button" class="text-link" data-hard-refresh>${esc(t("refreshNow"))}</button></span></p>
            <p>${icon("phone")}<span>${esc(t("tipHotline"))} <a href="tel:0365551920">0365 551 920</a></span></p>
        </div>
        <div class="help-actions">
            <button type="button" class="btn btn-light btn-large" id="helpGotIt">${esc(t("gotIt"))}</button>
            <button type="button" class="btn btn-primary btn-large" id="helpFindCar">${esc(t("findCarNow"))} ${icon("arrow")}</button>
        </div>
        <p class="help-version">${esc(t("versionLabel"))} ${esc(APP_VERSION || "—")}</p>`;
    $("#helpGotIt").onclick = () => closeModal("helpModal");
    $("#helpFindCar").onclick = () => {
        closeModal("helpModal");
        setTimeout(() => $("#cars").scrollIntoView({ behavior: "smooth" }), 200);
    };
}

function openHelp() {
    setMenu(false);
    renderHelp();
    openModal("helpModal");
    setTimeout(() => $("#helpGotIt")?.focus({ preventScroll: true }), 90);
}

stripRefreshParam();
applyStaticTranslations();
syncDateInputs();
bindEvents();
initAuth();
initDemoBar();
initNavigation();
initHeroCar();
initSpotlight();
initReveal();
loadCars();
checkForUpdate();
initDisclaimer();
