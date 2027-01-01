<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AdminSettingsController;
use App\Http\Controllers\Api\AgentDataController;
use App\Http\Controllers\Api\AgentLedgerController;
use App\Http\Controllers\Api\AgentTravellerController;
use App\Http\Controllers\Api\AirlineController;
use App\Http\Controllers\Api\AirportController;
use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\BlogController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BookingRequestController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\CmsController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\CountryController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerMarginController;
use App\Http\Controllers\Api\DepositController;
use App\Http\Controllers\Api\DepositDataController;
use App\Http\Controllers\Api\FileUploadController;
use App\Http\Controllers\Api\FlightController;
use App\Http\Controllers\Api\GroupTicketController;
use App\Http\Controllers\Api\HolidayPackageController;
use App\Http\Controllers\Api\HotDealController;
use App\Http\Controllers\Api\HotelController;
use App\Http\Controllers\Api\HotelMarginController;
use App\Http\Controllers\Api\HotelNomodCheckoutController;
use App\Http\Controllers\Api\HotelTabbyCheckoutController;
use App\Http\Controllers\Api\ModifyRequestController;
use App\Http\Controllers\Api\NewsletterSubscriberController;
use App\Http\Controllers\Api\NomodCheckoutController;
use App\Http\Controllers\Api\NomodWebhookController;
use App\Http\Controllers\Api\TabbyCheckoutController;
use App\Http\Controllers\Api\TabbyWebhookController;
use App\Http\Controllers\Api\TamaraCheckoutController;
use App\Http\Controllers\Api\TamaraWebhookController;
use App\Http\Controllers\Api\OfflineBookingController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PromoImageController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SegmentMarginController;
use App\Http\Controllers\Api\SeoSettingController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\TravelCalendarController;
use App\Http\Controllers\Api\UmrahPackageController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VisaController;
use App\Http\Controllers\Api\ZohoController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\NotificationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

// Register broadcasting routes for API clients (token-based authentication)
Broadcast::routes(['middleware' => ['auth:sanctum']]);
require __DIR__ . '/channels.php';

Route::post('/login/request-otp', [AuthenticatedSessionController::class, 'requestLoginOtp']);
Route::post('/login/verify-otp', [AuthenticatedSessionController::class, 'verifyLoginOtp']);
Route::middleware('auth:sanctum')->get('hakimi-booking-details', [BookingController::class, 'hakimiBookingDetails']);

Route::prefix('hotels')->group(function () {
    Route::get('suggestions', [HotelController::class, 'suggestions']);
    Route::post('search', [HotelController::class, 'search']);
    Route::post('search/more', [HotelController::class, 'searchMore']);
    Route::post('images', [HotelController::class, 'images']);
    Route::post('details', [HotelController::class, 'details']);
    Route::post('prebook', [HotelController::class, 'prebook'])->middleware('auth:sanctum');
    Route::get('prebooks/{prebookUuid}', [HotelController::class, 'showPrebook'])->middleware('auth:sanctum')->whereUuid('prebookUuid');
    Route::post('reservations', [HotelController::class, 'reserve'])->middleware('auth:sanctum');
    Route::post('payments/nomod/checkout', [HotelNomodCheckoutController::class, 'store'])
        ->middleware(['auth:sanctum', 'throttle:10,1']);
    Route::get('payments/nomod/{paymentAttempt}/status', [HotelNomodCheckoutController::class, 'show'])
        ->middleware(['auth:sanctum', 'throttle:30,1'])
        ->whereUuid('paymentAttempt');
    Route::post('payments/tabby/checkout', [HotelTabbyCheckoutController::class, 'store'])
        ->middleware(['auth:sanctum', 'throttle:10,1']);
    Route::get('payments/tabby/{paymentAttempt}/status', [HotelTabbyCheckoutController::class, 'show'])
        ->middleware(['auth:sanctum', 'throttle:30,1'])
        ->whereUuid('paymentAttempt');
    Route::get('bookings', [HotelController::class, 'bookings'])->middleware('auth:sanctum');
    Route::get('bookings/{bookingUuid}', [HotelController::class, 'showBooking'])->middleware('auth:sanctum')->whereUuid('bookingUuid');
    Route::post('bookings/{bookingUuid}/confirm', [HotelController::class, 'confirmReservation'])->middleware('auth:sanctum')->whereUuid('bookingUuid');
    Route::post('bookings/{bookingUuid}/details', [HotelController::class, 'refreshBookingDetails'])->middleware('auth:sanctum')->whereUuid('bookingUuid');
    Route::post('bookings/{bookingUuid}/cancel', [HotelController::class, 'cancelBooking'])->middleware('auth:sanctum')->whereUuid('bookingUuid');
});

Route::prefix('admin/hotels')->middleware('auth:sanctum')->group(function () {
    Route::get('bookings', [HotelController::class, 'adminBookings']);
    Route::get('bookings/{bookingUuid}', [HotelController::class, 'adminShowBooking'])->whereUuid('bookingUuid');
    Route::post('bookings/{bookingUuid}/details', [HotelController::class, 'adminRefreshBookingDetails'])->whereUuid('bookingUuid');
    Route::post('bookings/{bookingUuid}/cancel', [HotelController::class, 'adminCancelBooking'])->whereUuid('bookingUuid');

    Route::get('margins', [HotelMarginController::class, 'index']);
    Route::post('margins', [HotelMarginController::class, 'store']);
    Route::get('margins/{id}', [HotelMarginController::class, 'show'])->whereNumber('id');
    Route::put('margins/{id}', [HotelMarginController::class, 'update'])->whereNumber('id');
    Route::delete('margins/{id}', [HotelMarginController::class, 'destroy'])->whereNumber('id');
});

// full CRUD
Route::post('/subscribers', [NewsletterSubscriberController::class, 'store']);
Route::get('/subscribers', [NewsletterSubscriberController::class, 'index']);
Route::get('/subscribers/{id}', [NewsletterSubscriberController::class, 'show']);
Route::put('/subscribers/{id}', [NewsletterSubscriberController::class, 'update']);
Route::patch('/subscribers/{id}', [NewsletterSubscriberController::class, 'update']);
Route::delete('/subscribers/{id}', [NewsletterSubscriberController::class, 'destroy']);

// Hot Deals / Admin
Route::get('hot-deals', [HotDealController::class, 'index']);
Route::get('hot-deals/{hotDeal}', [HotDealController::class, 'show']);

Route::prefix('admin')->group(function () {
    Route::get('hot-deals', [HotDealController::class, 'adminIndex']);
    Route::post('hot-deals', [HotDealController::class, 'store']);
    Route::post('hot-deals/reorder', [HotDealController::class, 'reorder']);
    Route::post('hot-deals/send-mail', [HotDealController::class, 'sendSelectedHotDealsMail']);
    Route::get('hot-deals/{hotDeal}', [HotDealController::class, 'show']);
    Route::post('hot-deals/{hotDeal}', [HotDealController::class, 'update']);
    Route::put('hot-deals/{hotDeal}', [HotDealController::class, 'update']);
    Route::delete('hot-deals/{hotDeal}', [HotDealController::class, 'destroy']);
});

// Fare details are available during public flight search; provider credentials stay server-side.
Route::post('at/fare-breakdown', [FlightController::class, 'fetchAtFareBreakdown']);
Route::post('flights/at/stream', [FlightController::class, 'streamAtSearch']);

Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    $user = $request->user();
    $user->load('customer');
    $userData = $user->toArray();
    $userData['permissions'] = $user->getAllPermissions()->pluck('name');

    return response()->json($userData);
});

// Hosted checkout creation is authenticated; Nomod credentials and monetary
// values never cross the browser boundary.
Route::middleware(['auth:sanctum', 'throttle:10,1'])
    ->post('payments/nomod/checkout', [NomodCheckoutController::class, 'store']);
Route::middleware(['auth:sanctum', 'throttle:30,1'])
    ->get('payments/nomod/{paymentAttempt}/status', [NomodCheckoutController::class, 'show'])
    ->whereUuid('paymentAttempt');
Route::post('webhooks/nomod', [NomodWebhookController::class, 'handle'])
    ->middleware('throttle:120,1');

// Tabby: the status endpoint also verifies and captures from the Tabby API.
Route::middleware(['auth:sanctum', 'throttle:10,1'])
    ->post('payments/tabby/checkout', [TabbyCheckoutController::class, 'store']);
Route::middleware(['auth:sanctum', 'throttle:30,1'])
    ->get('payments/tabby/{paymentAttempt}/status', [TabbyCheckoutController::class, 'show'])
    ->whereUuid('paymentAttempt');
Route::post('webhooks/tabby', [TabbyWebhookController::class, 'handle'])
    ->middleware('throttle:120,1');

// Tamara: the status endpoint also authorises and captures through the Tamara API.
Route::middleware(['auth:sanctum', 'throttle:10,1'])
    ->post('payments/tamara/checkout', [TamaraCheckoutController::class, 'store']);
Route::middleware(['auth:sanctum', 'throttle:30,1'])
    ->get('payments/tamara/{paymentAttempt}/status', [TamaraCheckoutController::class, 'show'])
    ->whereUuid('paymentAttempt');
Route::post('webhooks/tamara', [TamaraWebhookController::class, 'handle'])
    ->middleware('throttle:120,1');

Route::middleware(['auth:sanctum'])->group(function () {
    Route::resource('users', UserController::class);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::post('coupons/generate', [\App\Http\Controllers\Api\CouponController::class, 'generate']);
    Route::apiResource('coupons', \App\Http\Controllers\Api\CouponController::class);
    Route::patch('coupons/{coupon}/status', [\App\Http\Controllers\Api\CouponController::class, 'updateStatus']);
});

Route::middleware(['auth:sanctum', 'log.route'])->group(function () {

    Route::get('admin/insights', [\App\Http\Controllers\Api\AdminInsightsController::class, 'overview']);
    Route::post('admin/bookings/mark-seen', [\App\Http\Controllers\Api\AdminInsightsController::class, 'markBookingSeen']);
    Route::post('admin/mark-seen', [\App\Http\Controllers\Api\AdminInsightsController::class, 'markSeen']);
    Route::get('admin/unseen-counts', [\App\Http\Controllers\Api\AdminInsightsController::class, 'unseenCounts']);
    Route::post('admin/sidebar-tab', [\App\Http\Controllers\Api\AdminInsightsController::class, 'markTab']);
    Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    Route::delete('/delete-activity-logs', [ActivityLogController::class, 'delete']);

    Route::get('uploads', action: [FileUploadController::class, 'index']);
    Route::post('uploads', [FileUploadController::class, 'store']);
    Route::delete('uploads/{file_name}', [FileUploadController::class, 'destroy']);

    Route::get('countries', [CountryController::class, 'index']);

    Route::resource('cities', CityController::class);
    Route::get('users-summary', [UserController::class, 'UsersSummary']);
    Route::post('/add-staff', [UserController::class, 'saveStaff']);
    Route::post('/update-staff', [UserController::class, 'updateStaff']);

    Route::put('update-status', [UserController::class, 'updateStatus']);
    Route::post('update-card-allowance', [UserController::class, 'updateCardAllowance']);
    Route::post('add-agent-data', [UserController::class, 'storAgentData']);

    Route::post('/agents', [AgentDataController::class, 'store']);
    Route::post('/save-admin-agent', [AgentDataController::class, 'saveAdminAgent']);

    Route::get('agentsData', [AgentDataController::class, 'show']);
    Route::post('update-agents-data', [AgentDataController::class, 'update']);
    Route::post('/deposit-data', [DepositDataController::class, 'store']);
    Route::get('/get-deposit-data', [DepositDataController::class, 'getAgentDeposits']);
    Route::delete('delete-deposit-data', [DepositDataController::class, 'destroy']);
    Route::post('/save-agent-margin', [AgentDataController::class, 'setAgentMargin']);
    Route::post('/save-agent-charges', [AgentDataController::class, 'setAgentCharges']);
    Route::post('/update-agent-charge-status', [AgentDataController::class, 'updateAgentChargeStatus']);
    Route::get('/show-all-charges', [AgentDataController::class, 'showAllCharges']);

    Route::get('/get-agents-deposits', [DepositDataController::class, 'getAllDepositsWithAgentData']);
    Route::get('/deposit-details', [DepositDataController::class, 'getDepositDetails']);
    Route::put('/update-deposit-status', [DepositDataController::class, 'updateDepositStatus']);
    Route::get('/approved-deposits-total', [DepositDataController::class, 'getApprovedDepositsTotal']);

    Route::get('flights', [FlightController::class, 'index']);
    Route::post('flight-quotes', [FlightController::class, 'createPriceQuote'])->middleware('auth:sanctum');

    Route::get('flight-quotes/{quoteUuid}/ancillaries', [FlightController::class, 'showQuoteAncillaries'])->middleware('auth:sanctum');
    Route::put('flight-quotes/{quoteUuid}/ancillaries', [FlightController::class, 'updateQuoteAncillaries'])->middleware('auth:sanctum');
    Route::get('flight-quotes/{quoteUuid}', [FlightController::class, 'showPriceQuote'])->middleware('auth:sanctum');
    // Throttled so codes cannot be guessed.
    Route::post('flight-quotes/{quoteUuid}/coupon', [FlightController::class, 'applyQuoteCoupon'])->middleware(['auth:sanctum', 'throttle:10,1']);
    Route::delete('flight-quotes/{quoteUuid}/coupon', [FlightController::class, 'removeQuoteCoupon'])->middleware('auth:sanctum');
    Route::get('flight/{id}/{supplier}/{isSooperFlight}', [FlightController::class, 'show']);
    Route::get('flight-quotation', [FlightController::class, 'sendQuotation']);

    Route::post('updateAirlineMargin', [AirlineController::class, 'updateAirline']);
    Route::post('airlines', [AirlineController::class, 'store']);
    Route::delete('airlines', [AirlineController::class, 'destroy']);

    Route::post('save-airport-margins', [AirportController::class, 'storeMargins']);

    Route::delete('delete-offline-booking', [OfflineBookingController::class, 'destroy']);
    Route::get('get-offline-booking-details', [OfflineBookingController::class, 'getFlightBookingDetails']);
    Route::get('get-offline-bookings', [OfflineBookingController::class, 'index']);
    Route::post('update-offline-booking', [OfflineBookingController::class, 'update']);
    Route::post('offline-bookings', [OfflineBookingController::class, 'store']);
    Route::post('send-offline-booking-email', [OfflineBookingController::class, 'sendEmail']);

    Route::post('bookings', [BookingController::class, 'store'])->middleware('auth:sanctum');
    Route::get('get-bookings', [BookingController::class, 'index']);
    Route::get('get-flight-booking-details', [BookingController::class, 'getBookingDetails']);
    // Route::post('cancel-pnr', [BookingController::class, 'cancelPnrDetails']);
    Route::post('void-booking', [BookingController::class, 'voidBooking']);
    Route::post('void-request', [BookingController::class, 'voidRequest']);

    // Void / refund requests: customers submit, admins approve or reject.
    Route::get('booking-requests', [BookingRequestController::class, 'index']);
    Route::get('booking-requests/counts', [BookingRequestController::class, 'counts']);
    Route::get('booking-requests/lookup', [BookingRequestController::class, 'lookup'])->middleware('throttle:30,1');
    Route::get('booking-requests/{id}', [BookingRequestController::class, 'show'])->whereNumber('id');
    Route::post('booking-requests', [BookingRequestController::class, 'store'])->middleware('throttle:10,1');
    Route::post('booking-requests/{id}/approve', [BookingRequestController::class, 'approve'])->whereNumber('id');
    Route::post('booking-requests/{id}/reject', [BookingRequestController::class, 'reject'])->whereNumber('id');
    Route::post('booking-requests/{id}/cancel', [BookingRequestController::class, 'cancel'])->whereNumber('id');

    Route::post('approve-booking', [BookingController::class, 'approveBooking']);
    Route::post('admin-booking', [BookingController::class, 'saveAdminBooking']);
    Route::get('get-admin-bookings', [BookingController::class, 'getAdminBookings']);
    Route::get('get-admin-booking', [BookingController::class, 'getAdminBooking']);

    Route::post('send-price-request', [BookingController::class, 'sendPriceRequest']);
    Route::get('get-customer-bookings', [BookingController::class, 'getCustomerBookings']);

    Route::get('agent-statment', [AgentLedgerController::class, 'index']);
    Route::get('profit-loss-report', [AgentLedgerController::class, 'profitLossReport']);

    Route::get('transactions', [TransactionController::class, 'index']);
    Route::post('transactions', [TransactionController::class, 'store']);
    Route::put('transactions', [TransactionController::class, 'update']);

    Route::resource('deposits', DepositController::class);

    Route::post('currencies', [CurrencyController::class, 'store']);
    Route::post('update-currencies', [CurrencyController::class, 'update']);
    Route::get('currencies/{code}/rate-history', [CurrencyController::class, 'rateHistory']);

    Route::get('banks', [BankController::class, 'index']);
    Route::post('banks', [BankController::class, 'store']);
    Route::put('banks', [BankController::class, 'update']);
    Route::delete('banks', [BankController::class, 'destroy']);

    Route::post('visas', [VisaController::class, 'store']);
    Route::put('visas', [VisaController::class, 'update']);
    Route::delete('visas', [VisaController::class, 'destroy']);
    Route::post('visa-header-images', [VisaController::class, 'saveVisaHeaderImages']);
    Route::delete('visa-header-images', [VisaController::class, 'deleteVisaHeaderImages']);

    Route::post('holidays', [HolidayPackageController::class, 'store']);
    Route::put('holidays', [HolidayPackageController::class, 'update']);
    Route::delete('holidays', [HolidayPackageController::class, 'destroy']);
    Route::post('holiday-header-images', [HolidayPackageController::class, 'saveHolidayHeaderImages']);
    Route::delete('holiday-header-images', [HolidayPackageController::class, 'deleteHolidayHeaderImages']);

    Route::post('umrah-packages', [UmrahPackageController::class, 'store']);
    Route::patch('umrah-packages', [UmrahPackageController::class, 'update']);
    Route::delete('umrah-packages', [UmrahPackageController::class, 'destroy']);
    Route::post('umrah-header-images', [UmrahPackageController::class, 'saveUmrahHeaderImages']);
    Route::delete('umrah-header-images', [UmrahPackageController::class, 'deleteUmrahHeaderImages']);

    Route::post('group-tickets', [GroupTicketController::class, 'store']);
    Route::put('group-tickets', [GroupTicketController::class, 'update']);
    Route::delete('group-tickets', [GroupTicketController::class, 'destroy']);

    Route::post('agent-profile', [SettingsController::class, 'saveAgentProfile']);

    Route::post('save-promo-image', [PromoImageController::class, 'store']);
    Route::post('update-promo-image', [PromoImageController::class, 'updateIsHome']);
    Route::delete('delete-promo-image', [PromoImageController::class, 'destroy']);

    Route::get('get-travellers', [AgentTravellerController::class, 'index']);
    Route::post('save-travellers', [AgentTravellerController::class, 'store']);
    Route::put('update-travellers', [AgentTravellerController::class, 'update']);
    Route::post('save-checkout-travellers', [AgentTravellerController::class, 'saveFromCheckout']);
    Route::delete('delete-travellers', [AgentTravellerController::class, 'destroy']);
    Route::get('get-my-travellers', [BookingController::class, 'getMyTravellers']);
    Route::post('assign-ticket-number', [BookingController::class, 'assignTicketNumber']);
    Route::patch('bookings/{booking}/ticket-details', [BookingController::class, 'updateTicketDetails'])
        ->middleware('auth:sanctum');

    Route::post('update-booking', [AdminSettingsController::class, 'updateBooking']);
    Route::get('get-booking-status-settings', [AdminSettingsController::class, 'getBookiongStatusSettings']);

    Route::get('get-customer-margin-values', [CustomerMarginController::class, 'index']);
    Route::post('save-customer-margin-values', [CustomerMarginController::class, 'update']);

    Route::get('/notifications', [NotificationController::class, 'getNotifications'])->middleware('auth:sanctum');
    Route::post('/notifications/read/{id}', [NotificationController::class, 'isReadNotification'])->middleware('auth:sanctum');
    // Route::delete('/notifications/{id}', [NotificationController::class, 'deleteNotification']);
    Route::delete('/notifications/clear-all', [NotificationController::class, 'clearAllNotifications'])->middleware('auth:sanctum');
    Route::get('/travel-calendar', [TravelCalendarController::class, 'calendar'])->middleware('auth:sanctum');
    Route::get('/travellers-by-date', [TravelCalendarController::class, 'travellers'])->middleware('auth:sanctum');

    // ///////public

    // /

    Route::resource('airports', AirportController::class);
    Route::get('/fetch-airport/{id}', [AirportController::class, 'show']);
    Route::get('get-promo-images', [PromoImageController::class, 'index']);
    Route::get('group-tickets', [GroupTicketController::class, 'index']);
    Route::get('umrah-packages', [UmrahPackageController::class, 'index']);
    Route::get('umrah-header-images', [UmrahPackageController::class, 'getUmrahHeaderImages']);
    Route::get('holiday-header-images', [HolidayPackageController::class, 'getHolidayHeaderImages']);
    Route::get('holidays', [HolidayPackageController::class, 'index']);
    Route::get('visas', [VisaController::class, 'index']);
    Route::get('visa-header-images', [VisaController::class, 'getVisaHeaderImages']);
    Route::get('airlines', [AirlineController::class, 'index']);
    Route::get('flight-providers', [FlightController::class, 'fetchProviders']);
    Route::post('sort-flights', [FlightController::class, 'sortFlights']);
    Route::get('flights', [FlightController::class, 'index']);
    Route::post('ancillaries', [BookingController::class, 'getAncillaries']);
    Route::post('cancel-pnr', [BookingController::class, 'cancelPnrDetails']);

    Route::post('confirm-pnr', [BookingController::class, 'confirmPnr']);

    Route::get('flight/{id}/{supplier}/{isSooperFlight}', [FlightController::class, 'show']);
    Route::get('get-customer-margin-values', [CustomerMarginController::class, 'index']);
    Route::post('save-customer-margin-values', [CustomerMarginController::class, 'update']);
    Route::get('get-booking-status-settings', [AdminSettingsController::class, 'getBookiongStatusSettings']);
    Route::get('get-customer-margin-values', [CustomerMarginController::class, 'index']);

    Route::get('countries', [CountryController::class, 'index']);
    Route::post('bookings', [BookingController::class, 'store'])->middleware('auth:sanctum');
    Route::get('get-customer-flight-booking-details', [BookingController::class, 'getCustomerBookingDetails']);

    Route::get('customers', [CustomerController::class, 'getCustomers']);
    Route::get('customer-data', [CustomerController::class, 'getCustomerData']);
    Route::put('customer-profile', [CustomerController::class, 'updateOwnProfile']);
    Route::post('update-customer-settings', [CustomerController::class, 'updateCustomerSettings']);
    Route::post('update-customer-data', [CustomerController::class, 'updateCustomerData']);
    Route::post('resend-verification-email', [CustomerController::class, 'resendVerificationEmail']);
    Route::get('sms-otp-browser-status', [UserController::class, 'getSmsOtpBrowserStatus']);
    Route::post('sms-otp-browser-status', [UserController::class, 'updateSmsOtpBrowserStatus']);

    Route::get('safepay-url', [BookingController::class, 'initiatePayment']);

    Route::post('send-payment-request', [PaymentController::class, 'createIntent']);
    Route::post('initialize-abhipay', [PaymentController::class, 'initializeAbhiPay']);
    Route::get('check-payment-status', [PaymentController::class, 'checkPaymentStatus']);

    Route::post('send-email', [BookingController::class, 'sendMail']);

    Route::post('save-keys', [ZohoController::class, 'store']);
    Route::get('fetch-keys', [ZohoController::class, 'getKeys']);
    Route::post('zoho-token', [ZohoController::class, 'getToken']);
    Route::get('zoho-organization', [ZohoController::class, 'getOrganization']);
    Route::get('zoho-contacts', [ZohoController::class, 'fetchOrCreateCustomer']);
    Route::get('create-invoice', [ZohoController::class, 'createInvoice']);

    Route::get('/test-email', function () {
        Mail::raw('This is a test email', function ($message) {
            $message->to('recipient@example.com')->subject('Test Email');
        });

        return 'Email sent';
    });
});

// Route::get('/auth/google', [GoogleController::class, 'redirect']);
Route::get('promotions/providers', [FlightController::class, 'fetchProviders']);
Route::get('promotions/countries', [PromotionController::class, 'getCountries']);
Route::resource('promotions', PromotionController::class);

Route::get('airports', [AirportController::class, 'index']);
Route::get('airport-default-suggestions', [AirportController::class, 'defaultSuggestions']);
Route::get('nearest-airports', [AirportController::class, 'nearest']);
Route::post('update-booking-amount', [BookingController::class, 'updateBookingAmount']);
Route::get('get-promo-images', [PromoImageController::class, 'index']);
Route::get('airports', [AirportController::class, 'index']);
Route::get('get-promo-images', [PromoImageController::class, 'index']);
Route::get('group-tickets', [GroupTicketController::class, 'index']);
Route::get('umrah-packages', [UmrahPackageController::class, 'index']);
Route::get('umrah-header-images', [UmrahPackageController::class, 'getUmrahHeaderImages']);
Route::get('holiday-header-images', [HolidayPackageController::class, 'getHolidayHeaderImages']);
Route::get('holidays', [HolidayPackageController::class, 'index']);
Route::get('visas', [VisaController::class, 'index']);
Route::get('visa-header-images', [VisaController::class, 'getVisaHeaderImages']);
Route::get('airlines', [AirlineController::class, 'index']);
Route::get('flights', [FlightController::class, 'index']);
Route::get('flight-providers', [FlightController::class, 'fetchProviders']);
Route::post('sort-flights', [FlightController::class, 'sortFlights']);
Route::get('flight/{id}/{supplier}/{isSooperFlight}', [FlightController::class, 'show']);
Route::get('get-customer-margin-values', [CustomerMarginController::class, 'index']);
Route::post('save-customer-margin-values', [CustomerMarginController::class, 'update']);
Route::get('get-booking-status-settings', [AdminSettingsController::class, 'getBookiongStatusSettings']);
Route::get('get-customer-margin-values', [CustomerMarginController::class, 'index']);
Route::get('countries', [CountryController::class, 'index']);
Route::post('bookings', [BookingController::class, 'store'])->middleware('auth:sanctum');
Route::get('get-customer-flight-booking-details', [BookingController::class, 'getCustomerBookingDetails']);
Route::get('ancillaries', [BookingController::class, 'getAncillaries']);
Route::get('get-pnr-details', [BookingController::class, 'getPnrDetails']);
Route::get('get-pnr-data', [BookingController::class, 'getPnrData']);
Route::get('get-public-bookings', [BookingController::class, 'getPublicBookings']);
Route::get('customer-settings', [CustomerController::class, 'getCustomerSettings']);
Route::post('update-customer-type', [CustomerController::class, 'updateCustomerType']);

Route::get('safepay-url', [BookingController::class, 'initiatePayment']);
Route::get('get-airport-margins', [AirportController::class, 'getMargins']);

Route::post('send-payment-request', [PaymentController::class, 'createIntent']);
Route::post('contact-messages', [ContactController::class, 'store'])
    ->middleware('throttle:5,10')
    ->name('api/contact-messages');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('admin/seo-settings/{page}', [SeoSettingController::class, 'show']);
    Route::post('admin/seo-settings/{page}', [SeoSettingController::class, 'update']);
});
Route::post('save-keys', [ZohoController::class, 'store']);
Route::get('fetch-keys', [ZohoController::class, 'getKeys']);
Route::post('zoho-token', [ZohoController::class, 'getToken']);
Route::get('zoho-organization', [ZohoController::class, 'getOrganization']);
Route::get('zoho-contacts', [ZohoController::class, 'fetchOrCreateCustomer']);
Route::get('create-invoice', [ZohoController::class, 'createInvoice']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('save-request', [ModifyRequestController::class, 'store']);
    Route::post('open-modify-request-chat', [ModifyRequestController::class, 'openChat']);
    Route::get('fetch-requests', [ModifyRequestController::class, 'index']);
    Route::get('fetch-modify-request-data', [ModifyRequestController::class, 'fetchModifyRequestData']);
    Route::post('update-modify-request-status', [ModifyRequestController::class, 'updateStatus']);
    Route::post('send-reply', [ModifyRequestController::class, 'addMessage']);
});
Route::get('currencies', [CurrencyController::class, 'index']);

Route::post('/save-popular-route', [CmsController::class, 'storePopularRoutes']);
Route::get('/fetch-popular-routes', [CmsController::class, 'getPopularRoutes']);
Route::get('/fetch-popular-route/{id}', [CmsController::class, 'getPopularRoute']);
Route::post('/update-popular-route/{id}', [CmsController::class, 'updatePopularRoute']);
Route::delete('/deletePopularRoute/{id}', [CmsController::class, 'deletePopularRoutes']);
Route::post('/send-popular-routes-mail', [CmsController::class, 'sendSelectedPopularRoutesMail']);
Route::get('/popular-routes', [CmsController::class, 'getPublicPopularRoutes']);
Route::get('/popular-routes/{slug}', [CmsController::class, 'getPublicPopularRoute']);
Route::post('/popular-routes/{id}/refresh-price', [CmsController::class, 'refreshPopularRoutePrice']);

Route::post('/save-top-airline', [CmsController::class, 'storeTopAirline']);
Route::get('/fetch-top-airlines', [CmsController::class, 'getTopAirlines']);
Route::get('/fetch-top-airline/{id}', [CmsController::class, 'getTopAirline']);
Route::post('/update-top-airline/{id}', [CmsController::class, 'updateTopAirline']);
Route::delete('/delete-top-airline/{id}', [CmsController::class, 'deleteTopAirline']);

Route::post('/save-blog', [BlogController::class, 'store']);
Route::post('/update-blog', [BlogController::class, 'update']);
Route::post('/send-blog-mail', [BlogController::class, 'sendSelectedBlogsMail']);
Route::get('/fetch-blogs', [BlogController::class, 'index']);
Route::get('/fetch-blog/{id}', [BlogController::class, 'show']);
Route::delete('/delete-blog/{id}', [BlogController::class, 'delete']);
Route::get('/blog/slugs', [BlogController::class, 'slugs']);
Route::get('/blog/{slug}', [BlogController::class, 'show']);
Route::get('roles', [RoleController::class, 'index']);
Route::post('roles', [RoleController::class, 'store']);
Route::put('roles/{id}', [RoleController::class, 'update']);
Route::delete('roles/{id}', [RoleController::class, 'destroy']);
Route::get('permissions', [RoleController::class, 'getPermissions']);
Route::get('segment-margins/providers', [FlightController::class, 'fetchProviders']);
Route::resource('segment-margins', SegmentMarginController::class);

Route::post('/submit-review', [ReviewController::class, 'store']);
Route::get('/fetch-reviews-approved', [ReviewController::class, 'approved']);
Route::get('/admin/fetch-reviews', [ReviewController::class, 'index']);
Route::post('/admin/approve-review/{id}', [ReviewController::class, 'approve']);
Route::delete('/admin/delete-review/{id}', [ReviewController::class, 'delete']);
Route::post('at/fare-rules', [FlightController::class, 'prepareAtFareRules']);
Route::post('at/free-ssr-baggage', [FlightController::class, 'fetchAtFreeSsrBaggage']);
