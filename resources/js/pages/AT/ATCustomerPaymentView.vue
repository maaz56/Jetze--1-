<template>
  <CheckoutLoadingOverlay
    v-if="actionLoading"
    title="Issuing your e-ticket"
    message="We are confirming your payment and issuing your ticket. Please do not refresh or close this page."
  />

  <div class="min-h-screen bg-gradient-to-br from-slate-50 via-slate-100/70 to-primary/[0.04] p-3 sm:p-4 lg:p-5">
    <div class="mx-auto max-w-7xl">
      <ATFlowLoader
        v-if="(isLoading || isPaymentLoading) && !actionLoading"
        title="Preparing payment"
        message="We are loading your booking, fare summary, and available payment methods."
        :fullscreen="false"
        :steps="['Booking', 'Fare', 'Pay']"
      />
      <!-- Main Container -->
      <div v-else class="grid grid-cols-1 items-start gap-3 sm:gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(340px,1fr)]">
        <!-- Payment Methods Section -->
        <div class="min-w-0 space-y-4">
          <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_12px_30px_-22px_rgba(15,23,42,0.35)]">
            <!-- Header and quote expiry live inside the payment shell. -->
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3.5 sm:px-5 sm:py-4">
              <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-primary">Secure checkout</p>
                <h1 class="mt-0.5 text-lg font-bold text-slate-900 sm:text-xl">Make Payment</h1>
              </div>
              <div :class="['inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1.5 text-xs sm:text-sm', isBookingExpired ? 'bg-red-50 text-destructive' : 'bg-slate-100 text-slate-600']">
                <ClockIcon class="h-4 w-4 shrink-0" />
                <div class="flex gap-1">
                  <p class="hidden font-medium sm:block">{{ isBookingExpired ? 'Expired' : 'Time left' }}</p>
                  <p class="font-bold tabular-nums">{{ getRemainingTime(bookingExpiryTime) }}</p>
                </div>
              </div>
            </div>

            <!-- Main Payment Section with Two Column Layout -->
            <div class="grid grid-cols-1 lg:grid-cols-[190px_minmax(0,1fr)]">
              <!-- Payment methods are intentionally visual only until their payment flows are enabled. -->
              <aside class="border-b border-slate-200 bg-slate-50/80 lg:border-b-0 lg:border-r">
                <div :class="['grid lg:block', paymentTabsGridClass]">
                    <button type="button" @click="activePaymentTab = 'wallet'" :class="[
                      'flex min-w-0 flex-col items-center justify-center gap-1.5 border-r border-slate-200 px-2 py-3 text-center text-xs font-semibold transition-colors lg:w-full lg:flex-row lg:justify-start lg:gap-3 lg:border-r-0 lg:px-4 lg:py-4 lg:text-left lg:text-sm',
                      activePaymentTab === 'wallet' ? 'border-b-2 border-b-primary bg-white text-primary lg:border-b lg:border-l-4' : 'text-slate-600 hover:bg-white'
                    ]" :aria-current="activePaymentTab === 'wallet' ? 'page' : undefined">
                      <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary lg:h-8 lg:w-8 lg:rounded">
                        <Wallet class="h-4 w-4 lg:h-5 lg:w-5" />
                      </span>
                      <span class="lg:hidden">Wallet</span><span class="hidden lg:inline">Wallet Balance</span>
                    </button>
                    <button type="button" v-on:click="activePaymentTab = 'debit-card'" :class="[
                      'flex min-w-0 flex-col items-center justify-center gap-1.5 border-r border-slate-200 px-2 py-3 text-center text-xs font-semibold transition-colors lg:w-full lg:flex-row lg:justify-start lg:gap-3 lg:border-r-0 lg:px-4 lg:py-4 lg:text-left lg:text-sm',
                      activePaymentTab === 'debit-card' ? 'border-b-2 border-b-primary bg-white text-primary lg:border-b lg:border-l-4' : 'text-slate-600 hover:bg-white'
                    ]" :aria-current="activePaymentTab === 'debit-card' ? 'page' : undefined">
                      <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary lg:h-8 lg:w-8 lg:rounded">
                        <CreditCard class="h-4 w-4 lg:h-5 lg:w-5" />
                      </span>
                      <span>Debit Card</span>
                    </button>
                    <button type="button" v-on:click="activePaymentTab = 'credit-card'" :class="[
                      'flex min-w-0 flex-col items-center justify-center gap-1.5 border-r border-slate-200 px-2 py-3 text-center text-xs font-semibold transition-colors lg:w-full lg:flex-row lg:justify-start lg:gap-3 lg:border-r-0 lg:px-4 lg:py-4 lg:text-left lg:text-sm',
                      activePaymentTab === 'credit-card' ? 'border-b-2 border-b-primary bg-white text-primary lg:border-b lg:border-l-4' : 'text-slate-600 hover:bg-white'
                    ]" :aria-current="activePaymentTab === 'credit-card' ? 'page' : undefined">
                      <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary lg:h-8 lg:w-8 lg:rounded">
                        <CreditCard class="h-4 w-4 lg:h-5 lg:w-5" />
                      </span>
                      <span>Credit Card</span>
                    </button>
                    <button v-if="isTabbyAvailable" type="button" v-on:click="activePaymentTab = 'tabby'" :class="[
                      'flex min-w-0 flex-col items-center justify-center gap-1.5 px-2 py-3 text-center text-xs font-semibold transition-colors lg:w-full lg:flex-row lg:justify-start lg:gap-3 lg:px-4 lg:py-4 lg:text-left lg:text-sm',
                      isTamaraAvailable ? 'border-r border-slate-200 lg:border-r-0' : '',
                      activePaymentTab === 'tabby' ? 'border-b-2 border-b-primary bg-white text-primary lg:border-b lg:border-l-4' : 'text-slate-600 hover:bg-white'
                    ]" :aria-current="activePaymentTab === 'tabby' ? 'page' : undefined">
                      <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-xs font-black text-primary lg:h-8 lg:w-8 lg:rounded">
                        t
                      </span>
                      <span>Tabby</span>
                    </button>
                    <button v-if="isTamaraAvailable" type="button" v-on:click="activePaymentTab = 'tamara'" :class="[
                      'flex min-w-0 flex-col items-center justify-center gap-1.5 px-2 py-3 text-center text-xs font-semibold transition-colors lg:w-full lg:flex-row lg:justify-start lg:gap-3 lg:px-4 lg:py-4 lg:text-left lg:text-sm',
                      activePaymentTab === 'tamara' ? 'border-b-2 border-b-primary bg-white text-primary lg:border-b lg:border-l-4' : 'text-slate-600 hover:bg-white'
                    ]" :aria-current="activePaymentTab === 'tamara' ? 'page' : undefined">
                      <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-xs font-black text-primary lg:h-8 lg:w-8 lg:rounded">
                        T
                      </span>
                      <span>Tamara</span>
                    </button>
                  <!-- <button type="button" @click="activePaymentTab = 'credit-card'" :class="[
                    'flex w-full min-w-[155px] items-center gap-3 border-r px-4 py-4 text-left text-sm font-medium transition-colors lg:border-b lg:border-r-0',
                    activePaymentTab === 'credit-card' ? 'border-primary bg-white text-primary lg:border-l-4' : 'border-slate-200 text-slate-800 hover:bg-white'
                  ]" :aria-current="activePaymentTab === 'credit-card' ? 'page' : undefined">
                    <CreditCard :class="['h-5 w-5 shrink-0', activePaymentTab === 'credit-card' ? 'text-primary' : 'text-slate-500']" />
                    <span>Credit Card</span>
                  </button>
                  <button type="button" @click="activePaymentTab = 'debit-card'" :class="[
                    'flex w-full min-w-[155px] items-center gap-3 border-r px-4 py-4 text-left text-sm font-medium transition-colors lg:border-b lg:border-r-0',
                    activePaymentTab === 'debit-card' ? 'border-primary bg-white text-primary lg:border-l-4' : 'border-slate-200 text-slate-800 hover:bg-white'
                  ]" :aria-current="activePaymentTab === 'debit-card' ? 'page' : undefined">
                    <Landmark :class="['h-5 w-5 shrink-0', activePaymentTab === 'debit-card' ? 'text-primary' : 'text-slate-500']" />
                    <span>Debit Card</span>
                  </button>
                  <button type="button" @click="activePaymentTab = 'tabby'" :class="[
                    'flex w-full min-w-[155px] items-center gap-3 border-r px-4 py-4 text-left text-sm font-medium transition-colors lg:border-b lg:border-r-0',
                    activePaymentTab === 'tabby' ? 'border-primary bg-white text-primary lg:border-l-4' : 'border-slate-200 text-slate-800 hover:bg-white'
                  ]" :aria-current="activePaymentTab === 'tabby' ? 'page' : undefined">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-primary/20 text-xs font-black text-primary">t</span>
                    <span>Tabby</span>
                  </button>
                  <button type="button" @click="activePaymentTab = 'tamara'" :class="[
                    'flex w-full min-w-[155px] items-center gap-3 border-r px-4 py-4 text-left text-sm font-medium transition-colors lg:border-b lg:border-r-0',
                    activePaymentTab === 'tamara' ? 'border-primary bg-white text-primary lg:border-l-4' : 'border-slate-200 text-slate-800 hover:bg-white'
                  ]" :aria-current="activePaymentTab === 'tamara' ? 'page' : undefined">
                    <span class="text-lg leading-none text-slate-900">♥</span>
                    <span>Tamara</span>
                  </button> -->
                </div>
              </aside>

              <!-- Right: Dynamic Information Box Based on Selected Method -->
              <div class="min-w-0 p-4 sm:p-5 lg:p-6">
                <div v-if="false" class="w-full">
                  <div class="flex items-center gap-3 text-primary">
                    <span class="flex h-10 w-10 items-center justify-center rounded border border-primary/20 bg-primary/10">
                      <CreditCard class="h-5 w-5" />
                    </span>
                    <h2 class="text-lg font-semibold">{{ activePaymentTab === 'credit-card' ? 'Card' : 'Debit Card' }}</h2>
                  </div>

                  <div class="mt-6 border border-slate-200 p-4 sm:p-6">
                    <button type="button" class="flex items-center gap-2 text-sm font-semibold text-slate-900">
                      <span class="text-slate-500">⌃</span>
                      Check out faster with saved details
                    </button>
                    <p class="mt-4 text-sm leading-6 text-slate-500">Save or use your details to check out faster wherever Checkout.com is available.</p>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                      <div>
                        <label class="block text-sm font-semibold text-slate-900">Email address <span class="font-normal text-slate-500">(optional)</span></label>
                        <input type="email" :value="bookingContact.email || ''" placeholder="you@example.com" class="mt-2 h-11 w-full rounded border border-slate-300 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />
                      </div>
                      <div>
                        <label class="block text-sm font-semibold text-slate-900">Phone number <span class="font-normal text-slate-500">(optional)</span></label>
                        <div class="mt-2 flex gap-2">
                          <div class="flex h-11 items-center rounded border border-slate-300 px-3 text-sm text-slate-700">+971</div>
                          <input type="tel" :value="bookingContact.phone || ''" placeholder="Phone number" class="h-11 min-w-0 flex-1 rounded border border-slate-300 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />
                        </div>
                      </div>
                    </div>
                    <p class="mt-3 text-xs leading-5 text-slate-500">By continuing, you agree to the payment provider terms and acknowledge its privacy notice.</p>

                    <div class="my-6 border-t border-slate-200"></div>

                    <label class="block text-sm font-semibold text-slate-900">Cardholder name</label>
                    <input type="text" placeholder="Jordan Smith" class="mt-2 h-11 w-full rounded border border-slate-300 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />

                    <label class="mt-4 block text-sm font-semibold text-slate-900">Card number</label>
                    <input type="text" inputmode="numeric" autocomplete="cc-number" placeholder="1234 1234 1234 1234" class="mt-2 h-11 w-full rounded border border-primary/40 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                      <div>
                        <label class="block text-sm font-semibold text-slate-900">Expiry date</label>
                        <input type="text" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" class="mt-2 h-11 w-full rounded border border-slate-300 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />
                      </div>
                      <div>
                        <label class="block text-sm font-semibold text-slate-900">Security code</label>
                        <input type="text" inputmode="numeric" autocomplete="cc-csc" placeholder="CVV" class="mt-2 h-11 w-full rounded border border-slate-300 px-3 text-sm outline-none focus:border-primary focus:ring-1 focus:ring-primary" />
                      </div>
                    </div>

                    <button type="button" class="mt-6 inline-flex h-12 w-full items-center justify-center gap-2 rounded bg-primary font-semibold text-white transition-colors hover:bg-primary/90">
                      <span>🔒</span> Pay
                    </button>
                  </div>
                </div>

                <div v-else-if="activePaymentTab === 'tabby' || activePaymentTab === 'tamara'" class="w-full">
                  <div class="flex items-center gap-3">
                    <span :class="['flex h-9 items-center justify-center rounded px-2 text-sm font-black', activePaymentTab === 'tabby' ? 'bg-primary/20 text-primary' : 'bg-primary text-white']">
                      {{ activePaymentTab === 'tabby' ? 'tabby' : 'tamara' }}
                    </span>
                    <h2 class="text-lg font-semibold text-slate-900">{{ activePaymentTab === 'tabby' ? 'Pay in 4. No interest, no fees.' : 'Pay in 3. No interest, no fees.' }}</h2>
                  </div>

                  <div class="mt-7 grid gap-6 sm:grid-cols-2">
                    <div>
                      <p class="text-lg font-semibold text-slate-900">Split your purchase</p>
                      <p class="text-sm text-slate-600">into monthly payments</p>
                      <button type="button" class="mt-4 rounded bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700">View options</button>
                    </div>
                    <ul class="space-y-3 text-sm text-slate-700">
                      <li class="flex items-center gap-3"><span class="text-primary">✦</span>Charged in AED by {{ activePaymentTab === 'tabby' ? 'Tabby' : 'Tamara' }}</li>
                      <li class="flex items-center gap-3"><span class="text-primary">▣</span>Use any card</li>
                      <li class="flex items-center gap-3"><span class="text-primary">♧</span>Buyer protection</li>
                    </ul>
                  </div>

                  <div class="mt-8 flex flex-col gap-4 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                      <p class="text-sm text-slate-500">Total payable amount</p>
                      <p class="mt-1 text-2xl font-bold text-slate-950">{{ formatSummaryTotal() }}</p>
                      <p class="mt-1 text-xs text-slate-500">Converted to AED at checkout.</p>
                    </div>
                    <TabbyCheckoutButton
                      v-if="activePaymentTab === 'tabby' && booking_id"
                      :booking-id="booking_id"
                      :disabled="isBookingExpired"
                    />
                    <TamaraCheckoutButton
                      v-else-if="activePaymentTab === 'tamara' && booking_id"
                      :booking-id="booking_id"
                      :disabled="isBookingExpired"
                    />
                    <button v-else type="button" disabled class="inline-flex min-h-12 items-center justify-center rounded bg-slate-200 px-7 py-3 font-semibold uppercase tracking-wide text-slate-500">Make Payment</button>
                  </div>
                </div>

                <!-- AbhiPay is temporarily disabled. Keep the markup for an easy re-enable. -->
                <div v-else-if="false && paymentMethod === 'abhipay-bank'" class="bg-blue-50 rounded p-6 border border-blue-100">
                  <div class="space-y-4">

                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          We will be redirecting you to Abhi Pay secure gateway for bank transfer. Complete your
                          transfer and you will be redirected back to confirm your Flight Booking.
                          (Rs 500 service fee will be charged for OneBill bank transfer)
                        </p>
                         <a
    :href="$router.resolve({ name: 'HowToPay' }).href"
    target="_blank"
    rel="noopener"
    class="flex items-start gap-1 text-primary text-sm underline hover:underline hover:text-primary/80 transition"
  >
    <!-- Icon -->
    

    How To Use AbhiPay Bank Transfer
   
    <ExternalLink class="w-3 h-3 mt-1"/>
  </a>
                      </div>
                    </div>

                    <!-- 🔹 Bill ID Section -->
                    <div v-if="billId" class="bg-white border border-green-200 rounded-lg p-4 shadow-sm">
                      <p class="text-xs text-slate-500 mb-1">Generated Bill ID</p>
                      <div class="flex items-center justify-between">
                        <span class="text-lg font-bold text-green-700 tracking-wide">
                          {{ billId }}
                        </span>

                        <!-- Optional Copy Button -->
                        <button @click="copyBillId"
                          class="text-xs bg-green-100 hover:bg-green-200 text-green-700 px-3 py-1 rounded transition">
                          Copy
                        </button>
                      </div>
                    </div>

                  </div>

                  <!-- Bottom Action Buttons -->
                  <div class="mt-4">

                    <!-- Buttons Row -->
                    <div class="flex gap-2">

                      <!-- Refresh / Check Status Button -->
                      <button v-if="billId" @click="checkPaymentStatus('abhipay-bank')"
                        class="w-12 flex items-center justify-center rounded bg-blue-100 hover:bg-blue-200 text-blue-700 transition disabled:opacity-50">

                        <RefreshCcw class="w-5 h-5" />

                      </button>

                      <!-- Generate / Regenerate Button -->
                      <button @click="handlePaymentMethod('abhipay-bank')" :disabled="isProcessing || isBookingExpired" :class="[
                        'flex-1 py-3 px-6 rounded font-semibold text-lg transition-all duration-300 flex items-center justify-center gap-2',
                        !isProcessing && !isBookingExpired
                          ? 'bg-green-600 hover:bg-green-700 text-white shadow-sm hover:shadow-xl'
                          : 'bg-slate-300 text-slate-600 cursor-not-allowed'
                      ]">

                        <span v-if="!billId">Generate Bill ID</span>
                        <span v-else>Regenerate Bill ID</span>

                        <span>→</span>
                      </button>

                    </div>

                    <!-- 🔹 Helper Message -->
                    <p v-if="billId" class="text-xs text-slate-500 mt-2 flex items-center gap-1">

                      <RefreshCcw class="w-3 h-3" />

                      Click refresh to check payment status after completing bank transfer

                    </p>

                  </div>


                </div>


                <!-- HBL Pay Info -->
                <div v-else-if="paymentMethod === 'hbl'" class="bg-blue-50 rounded p-6 border border-blue-100">
                  <div class="space-y-4">
                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          We will be redirecting you to HBL secure payment gateway. Enter your debit or credit card
                          details to complete payment. Service Fee of 3% will be charged for credit/debit card
                          transactions.
                        </p>
                      </div>
                    </div>
                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          Your card information is encrypted and secure. You will be redirected back once payment is
                          successful to get your Flight Booking confirmation.
                        </p>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- AbhiPay is temporarily disabled. Keep the markup for an easy re-enable. -->
                <div v-else-if="false && paymentMethod === 'abhipay'" class="bg-blue-50 rounded p-6 border border-blue-100">
                  <div class="space-y-4">
                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          Pay securely using your debit or credit card through Abhipay platform. Service Fee of 3% will
                          be charged for Visa/Master and Union card transactions. Fast and secure payment processing.
                        </p>
                      </div>
                    </div>
                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          Your payment is processed through Abhipay's encrypted gateway. You will receive confirmation
                          email immediately after successful payment completion.
                        </p>
                      </div>
                    </div>
                    <button @click="handlePaymentMethod('abhipay')" :disabled="!paymentMethod || isProcessing || isBookingExpired" :class="[
                      'w-full mt-4 py-3 px-6 rounded font-semibold text-lg transition-all duration-300 flex items-center justify-center gap-2',
                      paymentMethod && !isProcessing && !isBookingExpired
                        ? 'bg-green-600 hover:bg-green-700 text-white shadow-sm hover:shadow-xl'
                        : 'bg-slate-300 text-slate-600 cursor-not-allowed'
                    ]">
                      <span>Proceed to Pay {{ formatPaymentAmount() }}</span>
                      <span>→</span>
                    </button>
                  </div>
                </div>

                <!-- Wallet Info -->
                <div v-else-if="activePaymentTab === 'wallet'" class="w-full">
                  <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-primary/20 bg-primary/10 text-primary">
                      <Wallet class="h-5 w-5" />
                    </span>
                    <div>
                      <h2 class="text-lg font-bold text-slate-900">Jetze Wallet</h2>
                      <p class="text-xs text-slate-500 sm:text-sm">The fastest way to confirm your booking.</p>
                    </div>
                  </div>

                  <div class="mt-5 rounded-xl border border-primary/10 bg-primary/[0.04] p-3.5 text-sm leading-6 text-slate-700 sm:p-4">
                    <p>Pay directly from your Jetze wallet for instant booking confirmation.</p>
                    <ul class="mt-3 space-y-2 text-xs sm:text-sm">
                      <li class="flex gap-2.5"><span class="font-bold text-primary">✓</span><span>No additional payment fees.</span></li>
                      <li class="flex gap-2.5"><span class="font-bold text-primary">✓</span><span>Your booking is confirmed immediately after payment.</span></li>
                    </ul>
                  </div>

                  <div class="mt-5 flex flex-col gap-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                      <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total payable</p>
                      <p class="mt-1 text-2xl font-extrabold text-slate-950">{{ formatPaymentAmount() }}</p>
                    </div>
                    <button @click="handlePaymentMethod('wallet')" :disabled="!paymentMethod || isProcessing || isBookingExpired" :class="[
                      'inline-flex min-h-12 w-full items-center justify-center rounded-lg px-7 py-3 text-sm font-bold uppercase tracking-wide transition-colors sm:w-auto',
                      paymentMethod && !isProcessing && !isBookingExpired
                        ? 'bg-primary text-white hover:bg-primary/90'
                        : 'cursor-not-allowed bg-slate-200 text-slate-500'
                    ]">
                      {{ isProcessing ? 'Processing...' : 'Make Payment' }}
                    </button>
                  </div>
                </div>

                <!-- Nomod Hosted Checkout -->
                <div v-else-if="activePaymentTab === 'debit-card' || activePaymentTab === 'credit-card'" class="w-full">
                  <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded border border-primary/20 bg-primary/10 text-primary">
                      <CreditCard class="h-5 w-5" />
                    </span>
                    <div>
                      <h2 class="text-lg font-semibold text-primary">{{ activePaymentTab === 'debit-card' ? 'Debit Card' : 'Credit Card' }}</h2>
                      <p class="text-sm text-slate-500">Secure debit or credit card checkout.</p>
                    </div>
                  </div>

                  <NomodCheckoutButton
                    v-if="booking_id"
                    :booking-id="booking_id"
                    :disabled="isBookingExpired"
                  />
                </div>

                <!-- Default/Placeholder Info -->
                <div v-else class="bg-blue-50 rounded p-6 border border-blue-100">
                  <div class="space-y-4">
                    <div class="flex gap-3">
                      <div class="text-green-600 font-bold text-lg flex-shrink-0 mt-0.5">✓</div>
                      <div>
                        <p class="text-sm text-slate-700 leading-relaxed">
                          Select a payment method to see the available options and instructions.
                        </p>
                      </div>
                    </div>
                  </div>
                </div>

                <p class="mt-5 border-t border-slate-200 pt-4 text-xs leading-5 text-slate-500 sm:mt-6 sm:text-xs">
                  Your payment and personal information are protected with secure encryption.
                </p>

              </div>
            </div>
          </div>

        </div>

        <!-- Flight Summary Section -->
        <div class="lg:col-span-1">
          <div class="sticky top-6 space-y-4">
            <!-- Summary Card -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_12px_30px_-22px_rgba(15,23,42,0.35)]">
              <div class="flex items-center justify-between border-b border-primary/10 bg-gradient-to-r from-primary/[0.08] via-white to-sky-50 px-4 py-3.5">
                <div>
                  <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-primary">Your trip</p>
                  <h2 class="mt-0.5 text-lg font-bold text-slate-900">Flight summary</h2>
                </div>
                <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-primary shadow-sm ring-1 ring-primary/10">
                  Flight details
                </span>
              </div>

              <div class="space-y-3 p-3.5 sm:p-4">
              <details v-if="passengers.length" class="rounded-lg border border-slate-200 bg-slate-50/80 p-3.5">
                <summary class="flex cursor-pointer list-none items-center justify-between">
                  <h3 class="text-sm font-semibold text-slate-900">Passengers</h3>
                  <span class="flex items-center gap-2 text-xs font-medium text-slate-500">{{ passengers.length }} Total <span class="text-base leading-none">⌄</span></span>
                </summary>
                <div class="mt-3 space-y-2">
                  <div
                    v-for="(passenger, passengerIdx) in passengers"
                    :key="passenger.id || passengerIdx"
                    class="flex items-center justify-between rounded bg-white px-3 py-2"
                  >
                    <p class="text-sm font-medium text-slate-900">
                      {{ formatPassengerName(passenger) }}
                    </p>
                    <span class="text-xs uppercase tracking-wide text-slate-500">
                      {{ passenger.type || 'PAX' }}
                    </span>
                  </div>
                </div>
              </details>

              <!-- Contact details saved during checkout -->
              <details class="rounded-lg border border-slate-200 bg-slate-50/80 p-3.5">
                <summary class="flex cursor-pointer list-none items-center justify-between">
                  <h3 class="text-sm font-semibold text-slate-900">Contact Information</h3>
                  <span class="text-base leading-none text-slate-500">⌄</span>
                </summary>
                <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
                  <div>
                    <p class="text-xs text-slate-500">Email</p>
                    <p class="break-all font-medium text-slate-900">{{ bookingContact.email || '-' }}</p>
                  </div>
                  <div>
                    <p class="text-xs text-slate-500">Phone</p>
                    <p class="font-medium text-slate-900">{{ bookingContact.phone || '-' }}</p>
                  </div>
                  <div class="col-span-2">
                    <p class="text-xs text-slate-500">Country</p>
                    <p class="font-medium text-slate-900">{{ bookingContact.country || '-' }}</p>
                  </div>
                </div>
              </details>

              <!-- Flight Route -->
              <div class="rounded-lg border border-slate-200 p-3.5">
                <div class="flex items-center justify-between gap-3">
                  <h3 class="text-sm font-semibold text-slate-900">Flight itinerary</h3>
                  <button
                    type="button"
                    @click="showFlightSegments = true"
                    class="rounded border border-primary px-3 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary hover:text-white"
                  >
                    View segments
                  </button>
                </div>
                <div v-if="flightData?.leg?.flights?.[0]?.segments?.[0]" class="mt-4 flex items-center justify-between gap-3 rounded bg-slate-50 p-3">
                  <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900">
                      {{ flightData.leg.flights[0].segments[0].from?.iata }} → {{ flightData.leg.flights[0].segments[0].to?.iata }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                      {{ formatDateTime(flightData.leg.flights[0].segments[0].departure_at) }}
                    </p>
                  </div>
                  <span class="shrink-0 text-xs font-medium text-primary">{{ formatDuration(flightData.leg.flights[0].travel_time) }}</span>
                </div>
              </div>

              <Teleport to="body">
                <div v-if="showFlightSegments" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showFlightSegments = false">
                  <div class="max-h-[85vh] w-full max-w-3xl overflow-hidden rounded-lg bg-white shadow-xl">
                    <div class="flex items-start justify-between border-b border-slate-200 p-5">
                      <div>
                        <h2 class="text-lg font-semibold text-slate-900">Flight Segment Details</h2>
                        <p class="mt-1 text-sm text-slate-500">Detailed information about flight segments and layovers.</p>
                      </div>
                      <button type="button" @click="showFlightSegments = false" class="rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Close flight segment details">
                        <X class="h-5 w-5" />
                      </button>
                    </div>
                    <div class="max-h-[calc(85vh-88px)] overflow-y-auto p-5">
                <div v-for="(flight, flightIdx) in flightData?.leg?.flights" :key="flightIdx" class="mb-8 last:mb-0">
                  <!-- Route Header -->
                  <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                      <img :src="flight.marketing_carrier?.logo" :alt="flight.marketing_carrier?.name"
                        class="h-8 w-8 rounded-full border border-gray-200" />
                      <div>
                        <p class="font-medium text-gray-900">{{ flight.marketing_carrier?.name }}</p>
                        <p class="text-xs text-gray-500">Flight {{ flight.segments?.[0]?.flight_number }}</p>
                      </div>
                    </div>
                    <span class="rounded-full bg-primary/10 px-2 py-1 text-xs text-primary">
                      Cabin Class: {{ flight.segments?.[0]?.cabin_class === 'E' ? 'Economy' :
                        flight.segments?.[0]?.cabin_class ||
                      'Economy' }}
                    </span>
                  </div>

                  <!-- Flight Segments -->
                  <div v-for="(segment, sIdx) in flight.segments" :key="sIdx" class="relative">
                    <!-- Flight Segment -->
                    <div class="flex flex-col md:flex-row md:items-center gap-4 p-4 bg-gray-50 rounded">
                      <!-- Departure -->
                      <div class="flex-1">
                        <div class="flex items-start gap-3">
                          <div class="w-1 h-1 bg-primary rounded-full mt-2"></div>
                          <div>
                            <p class="text-sm font-semibold text-gray-900">
                              {{ formatDateTime(segment.departure_at) }}
                            </p>
                            <p class="text-base font-bold text-gray-900 mt-1">
                              {{ segment.from?.iata }}
                            </p>
                            <p class="text-xs text-gray-600">{{ segment.from?.name }}</p>
                          </div>
                        </div>
                      </div>
                      <!-- Flight Path -->
                      <div class="flex-1 flex flex-col items-center">
                        <p class="text-xs text-gray-500 mb-1">{{ formatFlightDuration(segment, flight.travel_time) }}</p>
                        <div class="w-full flex items-center">
                          <div class="w-2 h-2 bg-primary rounded-full"></div>
                          <div class="flex-1 h-0.5 bg-gradient-to-r from-primary to-primary/30"></div>
                          <div class="w-2 h-2 bg-primary rounded-full"></div>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Direct</p>
                      </div>

                      <!-- Arrival -->
                      <div class="flex-1 text-right">
                        <div class="flex items-start justify-end gap-3">
                          <div class="text-right">
                            <p class="text-sm font-semibold text-gray-900">
                              {{ formatDateTime(segment.arrival_at) }}
                            </p>
                            <p class="text-base font-bold text-gray-900 mt-1">
                              {{ segment.to?.iata }}
                            </p>
                            <p class="text-xs text-gray-600">{{ segment.to?.name }}</p>
                          </div>
                          <div class="w-1 h-1 bg-primary rounded-full mt-2"></div>
                        </div>
                      </div>
                    </div>
                  </div>


                </div>
                    </div>
                  </div>
                </div>
              </Teleport>



              <!-- Fare Breakdown -->
              <div class="lg:col-span-1">
                <div class="bg-white shadow-sm border border-gray-200 p-2 overflow-hidden">
                  <details>
                    <summary class="flex cursor-pointer list-none items-center justify-between p-4">
                      <h3 class="text-base font-semibold text-gray-900">Price Details</h3>
                      <span class="text-base leading-none text-slate-500">⌄</span>
                    </summary>
                    <div class="space-y-3 px-2 pb-2">
                    <div v-for="(flight, flightIndex) in flightData?.leg?.flights" :key="flightIndex">
                      <div v-for="(fare, fareIndex) in flight?.fares" :key="fareIndex">
                        <div v-if="selectedFares?.includes(fare.ref_id)" class="bg-gray-50 p-3 space-y-2">
                          <p class="text-xs font-semibold text-gray-700">
                            {{ flight.from?.iata }} → {{ flight.to?.iata }}
                          </p>
                          <div class="flex justify-between items-center">
                            <span class="text-xs text-gray-500">Base Fare</span>
                            <span class="text-xs font-medium">{{ formatSelectedFareMoney(fare) }}</span>
                          </div>
                          <div class="flex justify-between items-center">
                            <span class="text-xs text-gray-500">Taxes & Fees</span>
                            <span class="text-xs font-medium">{{ formatAmount(calculateTaxes(fare)) }}</span>
                          </div>
                          <div class="border-t border-gray-200 pt-2">
                            <div class="flex justify-between items-center">
                              <span class="text-sm font-medium text-gray-900">Subtotal</span>
                              <span class="text-sm font-semibold text-primary">{{ formatSelectedFareMoney(fare) }}</span>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                    </div>
                    <div class="flex p-2 justify-between items-center">
                      <span class="text-xs sm:text-sm text-gray-600">Add-ons</span>
                      <span class="text-xs sm:text-sm font-medium">{{ formatAmount(bookingDetails?.[0]?.add_ones_amount ||
                        0) }}</span>
                    </div>
                  </details>
                  <div v-if="isCardPaymentTab && paymentMoney" class="flex p-2 justify-between items-center">
                    <span class="text-xs sm:text-sm text-gray-600">{{ activePaymentTab === 'tabby' ? 'Tabby' : activePaymentTab === 'tamara' ? 'Tamara' : 'Card' }} Processing Fee ({{ activeCharge.percentage }}%)</span>
                    <span class="text-xs sm:text-sm font-medium">{{ formatCardFeeAmount() }}</span>
                  </div>
                  <div class="flex justify-between items-center bg-gray-50 p-2 rounded">
                    <span class="text-base sm:text-sm font-semibold text-gray-900">Total Amount</span>
                    <span class="text-sm sm:text-lg font-bold text-primary">{{ formatSummaryTotal() }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    </div>
    <div v-if="isLowBalanceDialogOpen"
      class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
      @click.self="isLowBalanceDialogOpen = false">
      <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6 transform transition-all">
        <div class="flex items-start justify-between mb-4">
          <h3 class="text-lg font-medium text-gray-900">Low Balance Warning</h3>
          <button @click="isLowBalanceDialogOpen = false" class="text-gray-400 hover:text-gray-500 focus:outline-none">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="mt-2">
          <p class="text-sm text-gray-500">
            Your wallet balance is insufficient to confirm this booking. Please add funds to your account.
          </p>
        </div>

        <div class="mt-6 flex justify-end space-x-3">
          <button @click="isLowBalanceDialogOpen = false"
            class="px-4 py-2 bg-white border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary">
            Cancel
          </button>
          <button @click="goToWalletDeposit"
            class="px-4 py-2 bg-primary border border-transparent rounded-md text-sm font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary/40">
            Go To Deposit
          </button>
        </div>
      </div>
    </div>
    <div v-if="showPaymentDialog" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
        <h3 class="text-lg font-medium mb-4">Pay with Card</h3>
        <div id="card-element" class="mb-4 p-3 border rounded bg-gray-50"></div>
        <div v-if="paymentError" class="text-red-500 text-sm mb-3">{{ paymentError }}</div>
        <div class="flex justify-end gap-3">
          <Button @click="closePaymentDialog">Cancel</Button>
          <Button @click="handlePayment" :disabled="processing || isBookingExpired" class="bg-primary text-white">
            <span v-if="processing" class="at-inline-spinner"></span>
            Pay {{ formatPaymentAmount() }}
          </Button>
        </div>
      </div>
    </div>
    <!-- Confirm Dialog -->
    <div v-if="isConfirmDialogOpen"
                        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
                        @click.self="!actionLoading && (isConfirmDialogOpen = false)">
                        <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6 transform transition-all">
                            <div class="flex items-start justify-between mb-4">
                                <h3 class="text-lg font-medium text-gray-900">Confirm Booking</h3>
                                <button @click="isConfirmDialogOpen = false" :disabled="actionLoading"
                                    class="text-gray-400 hover:text-gray-500 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div class="mt-2">
                                <p class="text-sm text-gray-500">
                                    Are you sure you want to confrim this booking?
                                </p>

                                <div v-if="error" class="mt-3 p-3 bg-red-100 text-red-700 rounded-md text-sm">
                                    {{ error }}
                                </div>
                            </div>

                            <div class="mt-6 flex justify-end space-x-3">
                                <button @click="isConfirmDialogOpen = false" :disabled="actionLoading"
                                    class="px-4 py-2 bg-white border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary disabled:cursor-not-allowed disabled:opacity-50">
                                    Cancel
                                </button>
                                <button @click="confirmBooking" :disabled="actionLoading"
                                    class="inline-flex items-center gap-2 px-4 py-2 bg-primary border border-transparent rounded-md text-sm font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary/40 disabled:cursor-not-allowed disabled:bg-slate-300">
                                    <span v-if="actionLoading" class="at-inline-spinner"></span>
                                    {{ actionLoading ? 'Confirming...' : 'Confirm Booking' }}
                                </button>
                            </div>
                        </div>
                    </div>
    <!-- Payment Modal (Dummy) -->
    <Teleport to="body">
      <div v-if="showPaymentModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
        @click.self="showPaymentModal = false">
        <div class="bg-white rounded shadow-2xl max-w-md w-full p-8">
          <div class="text-center mb-6">
            <div class="w-16 h-16 mx-auto mb-4 bg-primary/10 rounded-full flex items-center justify-center">
              {{ selectedMethod?.icon }}
            </div>
            <h2 class="text-2xl font-bold text-slate-900 mb-2">{{ paymentModalTitle }}</h2>
            <p class="text-slate-600 text-sm">{{ paymentModalDescription }}</p>
          </div>

          <div class="bg-slate-50 rounded p-4 mb-6 text-center">
            <p class="text-sm text-slate-600 mb-1">Amount to Pay</p>
            <p class="text-3xl font-bold text-primary">{{ formatPaymentAmount() }}</p>
          </div>

          <div class="space-y-3 mb-6">
            <input type="email" placeholder="Email Address"
              class="w-full px-4 py-3 border border-slate-300 rounded focus:outline-none focus:ring-2 focus:ring-primary" />
            <div v-if="selectedMethod?.id !== 'wallet'" class="text-xs text-slate-600 bg-blue-50 p-3 rounded">
              You will be redirected to the payment gateway. Please do not close the window.
            </div>
          </div>

          <div class="flex gap-3">
            <button @click="showPaymentModal = false"
              class="flex-1 px-4 py-3 border border-slate-300 rounded font-semibold text-slate-900 hover:bg-slate-50 transition-colors">
              Cancel
            </button>
            <button @click="completePayment" :disabled="isProcessing || isBookingExpired"
              class="flex-1 px-4 py-3 bg-primary hover:bg-primary/90 disabled:bg-slate-300 text-white rounded font-semibold transition-colors">
              <span v-if="isProcessing" class="at-inline-spinner"></span>
              {{ isProcessing ? 'Processing...' : 'Confirm Payment' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>

// State
const selectedMethod = ref(null)
const showFareDetails = ref(false)
const showPaymentModal = ref(false)
const isProcessing = ref(false)
const paymentMethod = ref('wallet')
const activePaymentTab = ref('wallet')
const showFlightSegments = ref(false)

// Fare data
const currency = ref('PKR')
const passengerFare = ref(0)
const seatCharge = ref(26279)
const serviceFee = ref(150)
const totalFare = computed(() => passengerFare.value + seatCharge.value + serviceFee.value)
import Button from "@/components/ui/button/Button.vue";
import { Plane, Users, Briefcase, ClockIcon, PrinterIcon, X, RefreshCcw, Landmark, CreditCard, Wallet, ExternalLink } from "lucide-vue-next";
import { useRoute, useRouter } from "vue-router";
import { useStore } from "vuex";
import { computed, onBeforeUnmount, onMounted, ref, nextTick, watch } from "vue";
import { useAuthStore } from "@/services/stores/auth";
import html2pdf from "html2pdf.js";
import moment from "moment";
import Badge from "@/components/ui/badge/Badge.vue";
import ATFlowLoader from "@/components/common/ATFlowLoader.vue";
import CheckoutLoadingOverlay from "@/components/common/CheckoutLoadingOverlay.vue";
import NomodCheckoutButton from "@/components/payment/NomodCheckoutButton.vue";
import TabbyCheckoutButton from "@/components/payment/TabbyCheckoutButton.vue";
import TamaraCheckoutButton from "@/components/payment/TamaraCheckoutButton.vue";
import { isTabbyEligiblePhone } from "@/lib/tabbyEligibility";
import { isTamaraEligiblePhone } from "@/lib/tamaraEligibility";
import { loadStripe } from "@stripe/stripe-js";
import axios from "axios";
import apiService from "@/services/store/apiService";
import {
  FETCH_BOOKING_DETAILS,
  FETCH_AGENT_DATA,
  FETCH_AGENT_LEDGER,
  SEND_EMAIL,
  CANCEL_BOOKING,
  CONFIRM_BOOKING,
  VOID_REQUEST,
  SEND_PAYMENT_REQUEST,
  FETCH_ANCILLARIES,
  PATCH_ANCILLARIES,
  FETCH_CUSTOMER_MARGIN,
  INITIALIZE_ABHI_PAY,
  CHECK_PAYMENT_STATUS,
} from "@/services/store/actions.type";
import { cn, formatAmount, formatAmountWithCurrency, calculateFinalPrice, calculateTypeMargin } from "@/lib/utils";

import { toast } from "vue3-toastify";
import { reactive } from "vue";
import { c } from "naive-ui"

const store = useStore();
const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

// Reactive state
const isBookingDetailsLoading = ref(true);
const isPnrDetailsLoading = ref(false);
const isAgentLoading = ref(true);
const actionLoading = ref(false);
const isLoading = computed(() =>
  isBookingDetailsLoading.value ||
  isPnrDetailsLoading.value ||
  isAgentLoading.value ||
  actionLoading.value ||
  store.getters["flight/isLoading"]
);
const isPaymentLoading = computed(() =>
  store.getters["payment/isLoading"]
);

const error = ref(null);
const custEmail = ref("");
const isEmailDialogOpen = ref(false);
const isConfirmDialogOpen = ref(false);
const isLowBalanceDialogOpen = ref(false);
const isVoidDialogOpen = ref(false);
const isChatOpen = ref(false);

const isDetailsInfoVisible = ref(true);

// Payment-related state
const showPaymentDialog = ref(false);
const processing = ref(false);
const paymentError = ref("");
const clientSecret = ref("");
const amount = ref(0);
const loading = ref(false);
const extraTotal = ref(0);
const typeMargin = ref(0);
const customerMarginAmt = ref(0);
const selectedFares = ref([]);
const baseAmount = ref(0);
const payment = ref(route?.query?.payment || null);

// Stripe
const stripe = ref(null);
const elements = ref(null);
const cardElement = ref(null);
const billId = ref();
const publicKey = ref(import.meta.env.VITE_STRIPE_KEY);

// Computed
const user = computed(() => authStore.user);
const user_id = computed(() => user.value?.id);
const isAdmin = computed(() => user.value?.role === 'admin');
const agentData = computed(() => store.getters["user/agentData"]);
const bookingDetails = computed(() => store.getters["flight/bookingDetails"]);
const agentLedger = computed(() => store.getters["ledger/agentLedgerData"]);
const isConfirmed = computed(() => store.getters["flight/isConfirmed"]);
const ancillaries = computed(() => store.getters["flight/ancillaries"]);
const airportMargins = computed(() => store.getters["airport/airportMargin"] || {});
const abhiPayResponse = computed(() => store.getters["payment/abhiPayResponse"]);
const paymentStatus = computed(() => store.getters["payment/paymentStatus"]);
const bookingExpiryTime = computed(() => bookingDetails.value?.[0]?.payment_expires_at || null);
const isBookingExpired = computed(() => {
  if (!bookingExpiryTime.value) return false;

  return new Date(bookingExpiryTime.value.replace(' ', 'T')).getTime() <= now.value;
});
const bookingContact = computed(() => {
  const booking = bookingDetails.value?.[0] || {};

  return {
    email: booking.main_email,
    phone: booking.main_phone,
    country: booking.main_country,
  };
});

/** Tabby is only offered for UAE/KSA mobile numbers entered by the customer. */
const isTabbyAvailable = computed(() => isTabbyEligiblePhone(bookingContact.value.phone));

watch(isTabbyAvailable, (available) => {
  if (!available && activePaymentTab.value === 'tabby') activePaymentTab.value = 'wallet';
});

/** Tamara is offered for KSA, UAE, Bahrain, Kuwait and Oman mobile numbers. */
const isTamaraAvailable = computed(() => isTamaraEligiblePhone(bookingContact.value.phone));

watch(isTamaraAvailable, (available) => {
  if (!available && activePaymentTab.value === 'tamara') activePaymentTab.value = 'wallet';
});

/** Tailwind needs complete class names, so map the visible tab count to one. */
const paymentTabsGridClass = computed(() => {
  const visibleTabs = 3 + (isTabbyAvailable.value ? 1 : 0) + (isTamaraAvailable.value ? 1 : 0);

  return { 3: 'grid-cols-3', 4: 'grid-cols-4', 5: 'grid-cols-5' }[visibleTabs];
});

/**
 * Read the permanent amount created from the checkout quote for this booking.
 */
const paymentMoney = computed(() => {
  const booking = bookingDetails.value?.[0];
  const snapshot = booking?.price_snapshot;
  const amount = snapshot?.selling_amount ?? booking?.selling_amount;
  const currencyCode = snapshot?.selling_currency ?? booking?.selling_currency;

  if (amount === null || amount === undefined || !currencyCode) {
    return null;
  }

  return {
    amount: Number(amount),
    currency: String(currencyCode).toUpperCase(),
  };
});

/** Admin-configured Nomod/Tabby/Tamara charges, used only to preview the total. */
const nomodCharge = ref({ percentage: 2.5, fixed: 0 });
const tabbyCharge = ref({ percentage: 0, fixed: 0 });
const tamaraCharge = ref({ percentage: 0, fixed: 0 });

const isCardPaymentTab = computed(() => ['debit-card', 'credit-card', 'tabby', 'tamara'].includes(activePaymentTab.value));
const activeCharge = computed(() => {
  if (activePaymentTab.value === 'tabby') return tabbyCharge.value;
  if (activePaymentTab.value === 'tamara') return tamaraCharge.value;

  return nomodCharge.value;
});

/** Mirror the backend checkoutMoney(); the backend stays the source of truth. */
const cardFeeAmount = computed(() => {
  if (!paymentMoney.value || Number.isNaN(paymentMoney.value.amount)) return 0;

  const fee = (paymentMoney.value.amount * activeCharge.value.percentage) / 100 + activeCharge.value.fixed;
  return Math.round(fee * 100) / 100;
});

async function fetchNomodCharge() {
  try {
    const response = await apiService.getCustomerSettings();
    const settings = response?.data?.data;
    const percentage = Number(settings?.nomod_percentage_charge);
    const fixed = Number(settings?.nomod_fixed_charge);

    nomodCharge.value = {
      percentage: Number.isFinite(percentage) ? percentage : 2.5,
      fixed: Number.isFinite(fixed) ? fixed : 0,
    };

    const tabbyPercentage = Number(settings?.tabby_percentage_charge);
    const tabbyFixed = Number(settings?.tabby_fixed_charge);
    tabbyCharge.value = {
      percentage: Number.isFinite(tabbyPercentage) ? tabbyPercentage : 0,
      fixed: Number.isFinite(tabbyFixed) ? tabbyFixed : 0,
    };

    const tamaraPercentage = Number(settings?.tamara_percentage_charge);
    const tamaraFixed = Number(settings?.tamara_fixed_charge);
    tamaraCharge.value = {
      percentage: Number.isFinite(tamaraPercentage) ? tamaraPercentage : 0,
      fixed: Number.isFinite(tamaraFixed) ? tamaraFixed : 0,
    };
  } catch (error) {
    console.error('Failed to load card charge settings:', error);
  }
}

/** Read the immutable AED value used for wallet eligibility checks. */
const walletRequiredAed = computed(() => {
  const booking = bookingDetails.value?.[0];
  const snapshot = booking?.price_snapshot;
  const amount = snapshot?.aed_amount ?? booking?.aed_amount;

  return Number(amount);
});

/** The ledger balance is always AED, even when the UI currency is switched. */
const walletBalanceAed = computed(() => Number(agentLedger.value?.balance));

/** Check wallet eligibility only with locked AED booking and AED ledger values. */
const hasSufficientWalletBalance = computed(() => {
  return Number.isFinite(walletRequiredAed.value)
    && Number.isFinite(walletBalanceAed.value)
    && walletBalanceAed.value >= walletRequiredAed.value;
});

/**
 * Format the locked quote amount with its own saved currency.
 */
function formatPaymentAmount() {
  if (!paymentMoney.value || Number.isNaN(paymentMoney.value.amount)) {
    return 'Price unavailable';
  }

  return formatAmountWithCurrency(paymentMoney.value.amount, paymentMoney.value.currency);
}

function formatCardFeeAmount() {
  return paymentMoney.value ? formatAmountWithCurrency(cardFeeAmount.value, paymentMoney.value.currency) : '';
}

/** Total shown in the summary, including the card fee when a card tab is active. */
function formatSummaryTotal() {
  if (!isCardPaymentTab.value || !paymentMoney.value || Number.isNaN(paymentMoney.value.amount)) {
    return formatPaymentAmount();
  }

  return formatAmountWithCurrency(paymentMoney.value.amount + cardFeeAmount.value, paymentMoney.value.currency);
}

/**
 * Format one selected flight fare using the converted value stored with the booking data.
 */
function formatSelectedFareMoney(fare) {
  const money = fare?.display_money;

  if (money?.currency && Number.isFinite(Number(money.amount))) {
    return formatAmountWithCurrency(money.amount, money.currency);
  }

  return formatAmount(calculateTotalFare(fare));
}

// Extra Services Dialog State - FIXED
const isExtraServicesOpen = ref(false);
// Initialize selectedAncillaries as a ref with proper structure
const selectedAncillaries = ref({}); // { passengerIndex: { groupCode: itemCode } }
const selectedAncillariesList = reactive([])

// Ancillaries computed properties - FIXED
const ancillariesData = computed(() => {
  try {
    return ancillaries.value?.ancillaries?.Body?.AirAncillaryItemsResponse?.AirAncillaryItemsResult || null;
  } catch {
    return null;
  }
});
const ancillarySegments = computed(() => {
  try {
    const data = ancillaries.value?.ancillaries?.Body?.AirAncillaryItemsResponse?.AirAncillaryItemsResult?.AncillaryItemResponses?.AncillaryItemResponse;
    return Array.isArray(data) ? data : (data ? [data] : []);
  } catch (e) {
    console.error("Failed to parse ancillary segments", e);
    return [];
  }
});
const CustomerMargin = computed(
  () => store.getters["customerMargin/customerMargin"],
);
const ancillaryGroups = computed(() => {
  // if (!ancillariesData.value?.AncillaryItemResponses?.AncillaryItemResponse?.AncillaryItemSets?.AncillaryItemSet) {
  //   return [];
  // }

  const sets = ancillariesData.value.AncillaryItemResponses.AncillaryItemResponse;
  return Array.isArray(sets) ? sets : [sets];
});

const passengers = computed(() => getPassengers(bookingDetails.value?.[0]) || []);
function fetchCustomerMarginValues() {
  store.dispatch("customerMargin/" + FETCH_CUSTOMER_MARGIN);
}
// Extra Services Total - FIXED


// Helper function to find ancillary item by code
const findAncillaryItem = (itemCode) => {
  for (const group of ancillaryGroups.value) {
    const items = group.AncillaryItems?.AncillaryItem;
    if (items) {
      const itemArray = Array.isArray(items) ? items : [items];
      const foundItem = itemArray.find(item => item['@attributes'].ItemCode === itemCode);
      if (foundItem) return foundItem;
    }
  }
  return null;
};

const pnrData = ref(null);
const sooperResponse = ref(null);
const flightData = ref(null);
// Instant-ticketing AT fares intentionally do not have a supplier PNR until
// after payment succeeds. Their persisted booking data is the authority for
// confirmation instead.
const isDeferredAtBooking = computed(() => pnrData.value?.deferred_at_booking === true);
let bookingSource = route.query.booking_source;
let flight_provider = route.query.flight_provider || route.query.provider || null;
let booking_id = route.query.booking_id;
let pnr = route.query.pnr;
const now = ref(Date.now())
const passengerCount = ref(1);
const agentAmount = ref(0);
const agentDiscount = ref(0);
const margin = ref(0);
const airportMargin = ref(0);
const savedMarginTotal = computed(() => {
  return (agentAmount.value + margin.value + airportMargin.value - agentDiscount.value) || 0;
});

let expiryInterval = null;
let isUnmounted = false;

onMounted(() => {
  expiryInterval = setInterval(() => {
    now.value = Date.now()
  }, 1000)
})

onBeforeUnmount(() => {
  isUnmounted = true;
  if (expiryInterval) clearInterval(expiryInterval);
});

const getRemainingTime = (expiry) => {
  if (!expiry) return 'N/A'

  // Parse expiry and get difference
  const expiryTime = new Date(expiry.replace(' ', 'T')).getTime()
  const diff = expiryTime - now.value
  if (diff <= 0) return 'Expired'

  // Calculate days, hours, minutes, seconds
  const days = Math.floor(diff / (1000 * 60 * 60 * 24))
  const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60))
  const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60))
  const seconds = Math.floor((diff % (1000 * 60)) / 1000)

  let result = ''
  if (days > 0) result += `${days}d `
  if (hours > 0 || days > 0) result += `${hours}h `
  result += `${minutes}m ${seconds.toString().padStart(2, '0')}s`

  return result
}
// Fetch functions
async function fetchAgent() {
  if (!user_id.value) return;
  try {
    await store.dispatch(`user/${FETCH_AGENT_DATA}`, { userId: user_id.value });
  } finally {
    isAgentLoading.value = false;
  }
}

async function fetchAgentLedger() {
  if (!user_id.value) return;
  await store.dispatch(`ledger/${FETCH_AGENT_LEDGER}`, { userId: user_id.value });
}

async function fetchBookingDetails() {
  if (!booking_id) {
    error.value = "No booking ID provided.";
    isBookingDetailsLoading.value = false;
    return;
  }
  try {
    await store.dispatch(`flight/${FETCH_BOOKING_DETAILS}`, {
      bookingId: booking_id,
      bookingSource: route.query.booking_source,
    });
    parseResponses();
    flightData.value = parseFlightData(bookingDetails.value[0]?.flight_data);
    calculateGrandTotal();
    // fetchAncillaries();
  } catch (err) {
    error.value = "Failed to fetch booking details.";
    toast.error(error.value);
  } finally {
    isBookingDetailsLoading.value = false;
  }
}

const wait = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

/**
 * AT may accept a hold before its CRS PNR is available. Re-check the existing
 * transaction twice after the page has rendered. This is intentionally a
 * direct API call (rather than a Vuex action) so it never enables the global
 * loading overlay.
 */
async function pollAtPnr() {
  const booking = bookingDetails.value?.[0];
  const provider = String(flight_provider || booking?.flight_provider || '').toLowerCase();
  const itineraryRef = String(booking?.itinerary_ref || '').trim();
  const transactionId = String(booking?.transaction_id || '').trim();
  let reservation = null;

  try {
    reservation = JSON.parse(booking?.pnr_response || 'null');
  } catch {
    // A malformed legacy response is not a reason to block an existing AT hold.
  }

  // Instant-ticketing AT fares deliberately do not have a supplier itinerary
  // until payment succeeds. Never call RetrieveBooking for them. Likewise, a
  // supplier lookup is impossible without CreateItinerary's transaction ID.
  if (
    provider !== 'at'
    || reservation?.deferred_at_booking === true
    || !transactionId
    || (itineraryRef && itineraryRef !== transactionId)
  ) {
    return;
  }

  for (let attempt = 1; attempt <= 2; attempt += 1) {
    await wait(2000);

    if (isUnmounted) return;

    try {
      const response = await apiService.get('/get-pnr-details', {
        params: {
          booking_id,
          flight_provider: 'at',
        },
      });
      const resolvedPnr = String(response.data?.pnr || '').trim();

      if (resolvedPnr && resolvedPnr !== transactionId) {
        // Keep subsequent payment/confirmation requests on the CRS PNR without
        // refreshing the page or turning on a loading state.
        pnr = resolvedPnr;
        if (bookingDetails.value?.[0]) {
          bookingDetails.value[0].itinerary_ref = resolvedPnr;
        }
        await router.replace({
          query: { ...route.query, pnr: resolvedPnr },
        });
        return;
      }
    } catch (pollError) {
      // The normal booking page remains usable; the second attempt still runs.
      console.warn(`AT PNR polling attempt ${attempt} failed.`, pollError);
    }
  }
}


function toggleSegmentAncillary(segIdx, pIdx, groupCode, item, event, paxType) {
  const itemCode = item['@attributes'].ItemCode;
  const amount = Number(item['@attributes'].ChargeAmount || 0);
  const currency = item['@attributes'].ChargeCurrency || 'PKR';

  const key = { segIdx, pIdx, groupCode, itemCode };

  if (event.target.type === 'checkbox') {
    if (event.target.checked) {
      selectedAncillariesList.push({ ...key, item, amount, currency, paxType });
    } else {
      const idx = selectedAncillariesList.findIndex(x =>
        x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode && x.itemCode === itemCode
      );
      if (idx > -1) selectedAncillariesList.splice(idx, 1);
    }
  } else {
    // Radio: clear others in same group, same passenger, same segment
    for (let i = selectedAncillariesList.length - 1; i >= 0; i--) {
      if (selectedAncillariesList[i].segIdx === segIdx &&
        selectedAncillariesList[i].pIdx === pIdx &&
        selectedAncillariesList[i].groupCode === groupCode) {
        selectedAncillariesList.splice(i, 1);
      }
    }
    selectedAncillariesList.push({ ...key, item, amount, currency, paxType });
  }
}
function getItemsArray(items) {
  return Array.isArray(items) ? items : [items];
}

// Updated total
const extraServicesTotal = computed(() => {
  return selectedAncillariesList.reduce((sum, anc) => sum + anc.amount, 0);
});
function hasAnySelectionInGroup(segIdx, pIdx, groupCode) {
  return selectedAncillariesList.some(x =>
    x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode
  );
}

// Apply and send to backend
function applyAncillariesAndClose() {
  patchAncillaryCharges();
  isExtraServicesOpen.value = false;
}
function isSegmentSelected(segIdx, pIdx, groupCode, itemCode) {
  return selectedAncillariesList.some(x =>
    x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode && x.itemCode === itemCode
  );
}
function clearSegmentGroup(segIdx, pIdx, groupCode) {
  for (let i = selectedAncillariesList.length - 1; i >= 0; i--) {
    if (selectedAncillariesList[i].segIdx === segIdx &&
      selectedAncillariesList[i].pIdx === pIdx &&
      selectedAncillariesList[i].groupCode === groupCode) {
      selectedAncillariesList.splice(i, 1);
    }
  }
}
function clearRadioSelection(pIdx, groupCode) {
  for (let i = selectedAncillariesList.length - 1; i >= 0; i--) {
    if (selectedAncillariesList[i].pIdx === pIdx && selectedAncillariesList[i].groupCode === groupCode) {
      selectedAncillariesList.splice(i, 1)
    }
  }
}

function removeSelectedSeat(segmentRPH, passengerIndex) {
  const key = `${segmentRPH}-${passengerIndex}`
  delete selectedSeats.value[key]
}

function parseResponses() {
  const booking = bookingDetails.value?.[0];
  if (!booking) return;
  try {
    const parsed = JSON.parse(booking.fare_reference || "[]");
    selectedFares.value = Array.isArray(parsed) ? parsed : [];
  } catch {
    selectedFares.value = [];
  }

  try { pnrData.value = JSON.parse(booking.pnr_response || null); } catch { }
  try { sooperResponse.value = JSON.parse(booking.sooper_response || null); } catch { }
}

function parseFlightData(data) {
  try { return JSON.parse(data); } catch { return {}; }
}

// Fare Calculations
function calculatePassengerFare(passenger, flightIndex) {
  const flight = flightData.value?.original?.leg?.flights?.[flightIndex] ?? flightData.value?.leg?.flights?.[flightIndex];
  const fare = flight?.fares?.[0];
  if (!fare) return 0;

  const basePrice = parseFloat(passenger?.base_price || 0);
  const systemFare = calculateFinalPrice(basePrice, fare.margin_amount, fare.margin_type, fare.amount_type);
  const agentMargin = parseFloat(agentData.value?.agent_data?.margin_amount || 0);
  const agentDiscount = parseFloat(agentData.value?.agent_data?.agent_discount || 0);

  return systemFare + agentMargin - agentDiscount;
}

function calculatePassengerTaxes(passenger) {
  return (
    parseFloat(passenger?.fee || 0) +
    parseFloat(passenger?.taxes || 0) +
    parseFloat(passenger?.surcharge || 0) +
    parseFloat(passenger?.service_charges || 0) +
    parseFloat(passenger?.ancillaries_charges || 0)
  );
}

function calculatePassengerFinalFare(passenger, flightIndex) {
  return calculatePassengerFare(passenger, flightIndex) + calculatePassengerTaxes(passenger);
}

function calculatePnrFinalFare() {
  const legs = pnrData.value?.data?.providers?.[0]?.legs || [];
  if (!legs.length) return 0;

  const flights = flightData.value?.original?.leg?.flights ?? flightData.value?.leg?.flights ?? [];
  const uniqueCarriers = {};
  flights.forEach(f => { if (f?.marketing_carrier?.name) uniqueCarriers[f.marketing_carrier.name] = f; });

  const systemFare = legs.reduce((legSum, leg) => {
    return legSum + (leg.passengers || []).reduce((pSum, p) => {
      const base = parseFloat(p?.base_price || 0);
      const carrierFare = Object.values(uniqueCarriers).reduce((cSum, f) => {
        const fare = f?.fares?.[0];
        return fare ? cSum + calculateFinalPrice(base, fare.margin_amount, fare.margin_type, fare.amount_type) : cSum;
      }, 0);
      return pSum + carrierFare;
    }, 0);
  }, 0);

  const extraCharges = legs.reduce((total, leg) => total + (leg.passengers || []).reduce((s, p) => s + calculatePassengerTaxes(p), 0), 0);
  const passengerCount = legs[0]?.passengers?.length || 0;
  const agentMargin = parseFloat(agentData.value?.agent_data?.margin_amount || 0) * legs.length * passengerCount;
  const agentDiscount = parseFloat(agentData.value?.agent_data?.agent_discount || 0) * legs.length * passengerCount;

  return systemFare + extraCharges + agentMargin - agentDiscount;
}

// Helpers
const getFlightLegs = (booking) => {
  const data = parseFlightData(booking?.flight_data);
  return data?.original?.leg?.flights ?? data?.leg?.flights ?? [];
};

const getPassengers = (booking) => {
  if (sooperResponse.value?.data?.booking?.booking?.providers?.[0]?.legs) {
    return sooperResponse.value.data.booking.booking.providers[0].legs
      .flatMap(l => l.passengers.map(p => p.passenger));
  }
  return booking?.pessangers ?? [];
};

const getFareLegs = () => pnrData.value?.data?.providers?.[0]?.legs ?? [];
const getBaggageLegs = () => pnrData.value?.data?.providers?.[0]?.legs ?? [];
const getBaggage = (pax, type) => pax.baggage_policies?.find(bp => bp.type === type)?.description ?? 'N/A';

const formatDateTime = (date) => moment.parseZone(date).format('DD MMM YYYY, HH:mm');
const formatDuration = (minutes) => moment.utc(moment.duration(minutes, 'minutes').asMilliseconds()).format('HH[h] mm[m]');
const formatPassengerName = (passenger) => {
  return [passenger?.title, passenger?.first_name, passenger?.last_name]
    .filter(Boolean)
    .join(' ');
};
const formatFlightDuration = (segment, fallbackDuration) => {
  const departure = moment.parseZone(segment?.departure_at);
  const arrival = moment.parseZone(segment?.arrival_at);

  if (departure.isValid() && arrival.isValid()) {
    const duration = arrival.diff(departure, 'minutes');

    if (duration >= 0) {
      return formatDuration(duration);
    }
  }

  return formatDuration(fallbackDuration);
};

const addExtraServicesToBooking = () => {
  const selected = extraServices.value.filter(s => s.selected);

  extraTotal.value = extraServicesTotal.value;

  // update booking total

  isExtraServicesOpen.value = false;

};
const isSeatMapOpen = ref(false)

// Selected seats state
const selectedSeats = ref({})

// Process seat map data
const processedSeatMapData = computed(() => {
  if (!ancillaries.value?.seatMap) return []

  const seatMapResponse = ancillaries.value.seatMap.Body?.AirSeatMapResponse?.AirSeatMapResult?.SeatMapResponses?.SeatMapResponse

  if (!seatMapResponse) return []

  // Convert to array if it's an object
  return Array.isArray(seatMapResponse) ? seatMapResponse : [seatMapResponse]
})

// Get seat CSS classes
const getSeatClasses = (seat, segmentIndex, traveler, rowNumber, seatNumber) => {
  const classes = []
  const TravelerRefNumber =
    traveler?.TravelerRefNumber?.["@attributes"]?.RPH
  // Base classes
  if (seat.Availability === 'NoSeatHere') {
    classes.push('bg-gray-100 border-gray-300 cursor-default')
  } else if (seat.Availability === 'SeatOccupied') {
    classes.push('bg-red-100 border-red-500 cursor-not-allowed')
  } else if (isSeatSelected(segmentIndex, TravelerRefNumber, rowNumber, seatNumber)) {
    classes.push('bg-primary/20 border-primary shadow-sm')
  } else {
    classes.push('bg-green-100 border-green-500 hover:bg-green-200')
  }

  // Feature-based classes
  if (seat.Features) {
    if (seat.Features.includes('ExitRow')) {
      classes.push('border-orange-300')
    }
    if (seat.Features.includes('Overwing')) {
      classes.push('border-blue-300')
    }
  }

  return classes.join(' ')
}

// Get seat tooltip
const getSeatTooltip = (seat) => {
  if (seat.Availability === 'NoSeatHere') return 'No seat'

  const features = []
  let price = 'Free'

  if (seat.Features) {
    if (seat.Features.includes('Window')) features.push('Window')
    if (seat.Features.includes('Aisle')) features.push('Aisle')
    if (seat.Features.includes('ExitRow')) features.push('Exit Row')
    if (seat.Features.includes('Overwing')) features.push('Overwing')
  }

  if (seat.Service?.Fee?.['@attributes']?.Amount) {
    price = `${seat.Service.Fee['@attributes'].Amount} ${seat.Service.Fee['@attributes'].CurrencyCode}`
  }

  const status = seat.Availability === 'SeatOccupied' ? 'Occupied' : 'Available'
  const featureText = features.length > 0 ? `Features: ${features.join(', ')}` : ''

  return `${status} | ${price}${featureText ? ` | ${featureText}` : ''}`
}

// Check if seat is selected
const isSeatSelected = (segmentIndex, passengerIndex, rowNumber, seatNumber) => {
  const key = `${segmentIndex}-${passengerIndex}`
  return selectedSeats.value[key]?.row === rowNumber && selectedSeats.value[key]?.seat === seatNumber
}

// Select seat
const selectSeat = (segmentRPH, traveler, rowNumber, seatNumber, seatData) => {
  if (seatData.Availability === 'NoSeatHere' || seatData.Availability === 'SeatOccupied') {
    return
  }
  const TravelerRefNumber =
    traveler?.TravelerRefNumber?.["@attributes"]?.RPH || null;
  const key = `${segmentRPH}-${TravelerRefNumber}`

  // If already selected, deselect it
  if (selectedSeats.value[key]?.row === rowNumber && selectedSeats.value[key]?.seat === seatNumber) {
    delete selectedSeats.value[key]
  } else {
    // Select new seat
    selectedSeats.value[key] = {
      row: rowNumber,
      seat: seatNumber,
      travelerRefNumber: TravelerRefNumber,
      RPH: segmentRPH,
      price: seatData.Service?.Fee?.['@attributes']?.Amount || 0,
      currency: seatData.Service?.Fee?.['@attributes']?.CurrencyCode || 'PKR',
      features: seatData.Features ? seatData.Features.filter(f => !f.includes('Other_')).join(', ') : ''
    }
  }
}

// Get selected seat info
const getSelectedSeat = (segmentIndex, passengerIndex) => {
  const key = `${segmentIndex}-${passengerIndex}`
  const selected = selectedSeats.value[key]
  return selected ? `${selected.row}${selected.seat}` : null
}

const getSelectedSeatPrice = (segmentIndex, passengerIndex) => {
  const key = `${segmentIndex}-${passengerIndex}`
  return selectedSeats.value[key]?.price || 0
}

const getSelectedSeatFeatures = (segmentIndex, passengerIndex) => {
  const key = `${segmentIndex}-${passengerIndex}`
  return selectedSeats.value[key]?.features || ''
}

// Total seats cost
const totalSeatsCost = computed(() => {
  return Object.values(selectedSeats.value).reduce((total, seat) => {
    return total + (parseFloat(seat.price) || 0)
  }, 0)
})

// Get passenger traveler reference
const getPassengerTravelerRef = (pIdx) => {
  if (!pnrData.value?.Body?.AirBookResponse?.AirBookResult?.AirReservation?.TravelerInfo?.AirTraveler) return null;

  const travelers = pnrData.value.Body.AirBookResponse.AirBookResult.AirReservation.TravelerInfo.AirTraveler;
  const traveler = Array.isArray(travelers) ? travelers[pIdx] : travelers;

  return traveler?.TravelerRefNumber?.["@attributes"]?.RPH || null;
}

// Format date time

// Dialog methods
const openSeatMap = () => {
  isSeatMapOpen.value = true
}

const closeSeatMap = () => {
  isSeatMapOpen.value = false
}

// Confirm seat selection
const confirmSeatSelection = () => {
  const seatData = {
    selectedSeats: selectedSeats.value,
    totalCost: totalSeatsCost.value,
    segments: processedSeatMapData.value.map((segment, index) => ({
      segmentIndex: index,
      flightNumber: segment.FlightSegmentInfo['@attributes'].FlightNumber,
      departure: segment.FlightSegmentInfo.DepartureAirport['@attributes'].LocationCode,
      arrival: segment.FlightSegmentInfo.ArrivalAirport['@attributes'].LocationCode
    }))
  }

  store.dispatch("flight/" + PATCH_ANCILLARIES, {
    flight_provider: flight_provider,
    pnr: pnrData.value,
    selectedSeats: seatData,
  })
  closeSeatMap()
}

// Reset selections when dialog closes
watch(isSeatMapOpen, (newVal) => {
  if (!newVal) {
    // Optional: Keep selections or reset them
    // selectedSeats.value = {}
  }
})
// Initialize selectedAncillaries when passengers change - NEW
watch(passengers, (newPassengers) => {
  if (newPassengers.length > 0) {
    // Initialize structure for each passenger
    const initialSelections = {};
    newPassengers.forEach((_, index) => {
      initialSelections[index] = {};
    });
    selectedAncillaries.value = initialSelections;
  }
}, { immediate: true });

watch(payment, () => {
  // AbhiPay callback-status handling is temporarily disabled.
  if (false && payment.value == true) {
    checkPaymentStatus();
  }
})

watch(paymentMethod, () => {
  // Recalculate using the latest base amount, then apply payment-method adjustments.
  calculateGrandTotal();
});

// Payment Methods Handler
function handlePaymentMethod(type) {
  if (isBookingExpired.value) {
    toast.error('This booking has expired. Please search again before paying.');
    return;
  }

  paymentMethod.value = type;
  // Ensure `amount` is up-to-date before any payment initialization call.
  calculateGrandTotal();

  if (type === "wallet") {
    //  confirmBooking();
    handleConfirmDialogOpen();
  } else if (type === "stripe") {
    openPaymentDialog();
  } else if (type === "alrajhi") {
    payNow();
  } else if (false && (type === "abhipay" || type === "abhipay-bank")) {
    // AbhiPay is temporarily disabled.
    initializeAbhiPay();
  }

}

function selectPaymentMethod(type) {
  if (isBookingExpired.value) return;

  paymentMethod.value = type;
}
async function initializeAbhiPay() {
  if (isBookingExpired.value) return;

  store.dispatch('payment/' + INITIALIZE_ABHI_PAY, {
    amount: amount.value,
    currency: 'PKR',
    booking_id: booking_id,
    paymentMethod: paymentMethod.value,
    callback_url: `${window.location.origin}/customer-payment-view?booking_id=${booking_id}&flight_mode=${route.query.flight_mode}&flight_id=${route.query.flight_id}&flight_provider=${route.query.flight_provider}&booking_source=${route.query.booking_source}&pnr=${route.query.pnr}&payment=true`,
  })
}

watch(abhiPayResponse, () => {
  if (paymentMethod?.value === "abhipay") {
    const url = abhiPayResponse.value?.response?.payload?.paymentUrl;
    if (url) {
      window.location.href = url;
    }
  } else if (paymentMethod?.value === "abhipay-bank") {
    billId.value = abhiPayResponse?.value?.response?.payload?.consumerNumber
  }
});

const copyBillId = () => {
  if (!billId.value) return;
  navigator.clipboard.writeText(billId.value);
};
// Wallet Confirmation
async function handleConfirmDialogOpen() {
  // Admin confirmations do not use an agent wallet. Keep this aligned with
  // the backend so admins never get redirected to the deposit page.
  if (isAdmin.value) {
    isConfirmDialogOpen.value = true;
    return;
  }

  // Refresh first so the check uses the latest AED wallet balance.
  await fetchAgentLedger();

  if (!hasSufficientWalletBalance.value) {
    isLowBalanceDialogOpen.value = true;
  } else {
    isConfirmDialogOpen.value = true;
  }
}

/** Close the warning and open the wallet deposit page. */
function goToWalletDeposit() {
    isLowBalanceDialogOpen.value = false;
  router.push({
    name: 'CustomerProfile',
    query: { tab: 'deposits' },
  });
}

watch(paymentStatus, () => {
  if (paymentStatus.value?.response === 'APPROVED' || paymentStatus.value?.response === 'PAID') {
    confirmBooking();
  }
});


async function confirmBooking() {
    if (actionLoading.value) {
        return;
    }

    error.value = '';
    actionLoading.value = true;

    // Recheck immediately before customer confirmation in case another wallet
    // action changed the balance. Admins are exempt from wallet validation.
    try {
        if (!isAdmin.value) {
            await fetchAgentLedger();
        }
        if (!isAdmin.value && !hasSufficientWalletBalance.value) {
            isConfirmDialogOpen.value = false;
            isLowBalanceDialogOpen.value = true;
            return;
        }

        // A normal AT reservation must have a PNR. Deferred instant bookings
        // deliberately do not: the backend creates their itinerary from the
        // stored booking parameters only after the wallet payment is approved.
        if (!pnr && !isDeferredAtBooking.value) {
            error.value = "No PNR provided.";
            return;
        }

        await store.dispatch("flight/" + CONFIRM_BOOKING, {
            pnr: pnr || null,
            bookingId: bookingDetails.value[0].id,
            TUI: pnrData.value?.TUI ?? "null",
            pnrData: pnrData.value ?? "null",
            FareType : pnrData.value?.FareType ?? "null",
            net_amount: pnrData.value?.NetAmount ?? "null",
            booking_status: "ticketed",
            booking_source: route.query.booking_source,
            flight_provider: route.query.flight_provider,
            // Confirming always tickets the booking (StartPay HP). HB only places
            // the initial hold when the booking is created.
            bookingType: "HP",
        });

        isConfirmDialogOpen.value = false;
        await fetchBookingDetails();
    } finally {
        actionLoading.value = false;
    }
}

// Alrajhi Payment
const payNow = async () => {
  loading.value = true;
  try {
    const { data } = await axios.post('/api/arb/initiate', {
      amount: amount.value || amount.value,
      flight_id: route.query.flight_id || flightData.value?.id || null,
      booking_id: bookingDetails?.value?.[0]?.id || booking_id,
      booking_uuid: pnrData.value?.data?.uuid ?? "null",
      pnr: bookingDetails?.value?.[0]?.itinerary_ref || pnr,
      flight_mode: "B2B",
      booking_source: route.query.booking_source,
      flight_provider: route.query.flight_provider || route.query.provider || null,
    });
    if (data.redirect_url) {
      window.location.href = data.redirect_url;
    } else {
      toast.error('Payment initialization failed.');
    }
  } catch (error) {
    console.error(error);
    toast.error('Error initiating Alrajhi payment');
  } finally {
    loading.value = false;
  }
};

watch(isConfirmed, () => {
  if (isConfirmed.value == true) {
    router.push({
      name: "BookingsDetails",
      query: {
        flight_id: route.query.flight_id,
        booking_id: bookingDetails?.value?.[0].id,
        pnr: bookingDetails?.value?.[0].itinerary_ref,
        flight_mode: "B2C",
        booking_source: route.query.booking_source,
        flight_provider: route.query.flight_provider,
      },
    });
  }
});
watch(bookingDetails, () => {
  billId.value = bookingDetails?.value?.[0]?.invoice_id;
  const booking = bookingDetails?.value?.[0] || null;
  if (booking) {
    passengerCount.value = parseInt(booking?.pessangers?.length || 1);
    agentAmount.value = parseFloat(booking?.agent_markup || 0);
    agentDiscount.value = parseFloat(booking?.agent_discount || 0);
    margin.value = parseFloat(booking?.agent_margin || 0);
    airportMargin.value = parseFloat(booking?.airport_margin_amount || 0);
  }
  if (bookingDetails?.value?.[0]?.flight_data) {
    flightData.value = parseFlightData(bookingDetails.value[0]?.flight_data);
    calculateGrandTotal();
  }
  // AbhiPay callback-status handling is temporarily disabled.
  if (false && payment.value == 'true') {
    checkPaymentStatus('abhipay');
  }
  if (false && billId.value) {
    checkPaymentStatus('abhipay-bank');
  }
}, { immediate: true })

function checkPaymentStatus(type) {
  store?.dispatch('payment/' + CHECK_PAYMENT_STATUS, {
    paymentMethod: type,
    booking_id: bookingDetails?.value?.[0]?.id,
  })
}
// Stripe Payment
const openPaymentDialog = async () => {
  if (isBookingExpired.value) return;

  showPaymentDialog.value = true;
  await nextTick();
  await initializeStripe();

  const container = document.getElementById('card-element');
  if (container && !container.hasChildNodes()) {
    cardElement.value.mount('#card-element');
  }
};

const closePaymentDialog = () => {
  showPaymentDialog.value = false;
  paymentError.value = "";
  if (cardElement.value) cardElement.value.clear();
};

const initializeStripe = async () => {
  if (stripe.value) return;

  try {
    stripe.value = await loadStripe(publicKey.value);
    if (!stripe.value) throw new Error("Stripe failed to load");

    elements.value = stripe.value.elements();
    cardElement.value = elements.value.create('card', {
      style: {
        base: {
          fontSize: '16px',
          color: '#32325d',
          '::placeholder': { color: '#aab7c4' },
        },
      },
    });

    cardElement.value.on('change', (event) => {
      paymentError.value = event.error ? event.error.message : '';
    });
  } catch (err) {
    console.error(err);
    toast.error("Failed to load payment form.");
  }
};

const handlePayment = async () => {
  if (isBookingExpired.value) {
    toast.error('This booking has expired. Please search again before paying.');
    return;
  }

  if (!stripe.value || !cardElement.value) {
    toast.error("Payment form not ready.");
    return;
  }

  processing.value = true;

  try {
    const response = await store.dispatch('flight/' + SEND_PAYMENT_REQUEST, {
      amount: Math.round(amount.value * 100),
      currency: 'sar',
      booking_id: booking_id,
    });

    clientSecret.value = response?.clientSecret;
    if (!clientSecret.value) throw new Error("No client secret");

    const result = await stripe.value.confirmCardPayment(clientSecret.value, {
      payment_method: { card: cardElement.value },
    });

    if (result.error) {
      paymentError.value = result.error.message;
      toast.error(result.error.message);
    } else {
      toast.success("Payment successful!");
      closePaymentDialog();
      confirmBooking();
    }
  } catch (err) {
    toast.error("Payment failed. Try again.");
  } finally {
    processing.value = false;
  }
};

// Void & Print
function voidRequest() {
  store.dispatch("flight/" + VOID_REQUEST, {
    pnr: pnr,
    booking_uuid: pnrData.value?.data?.uuid ?? "null",
    billable_price: pnrData.value?.data?.billable_price ?? "null",
    currency: pnrData.value?.data?.currency?.code ?? "null",
    bookingId: bookingDetails.value[0].id,
    booking_status: "voided",
    booking_source: route.query.booking_source,
  });
  isVoidDialogOpen.value = false;
  fetchBookingDetails();
}
function patchAncillaryCharges() {
  store.dispatch("flight/" + PATCH_ANCILLARIES, {
    flight_provider: flight_provider,
    pnr: pnrData.value,
    selectedAncillaries: selectedAncillariesList.map(item => ({
      segIdx: item.segIdx,
      segmentRPH: ancillarySegments.value[item.segIdx]?.FlightSegmentInfo['@attributes'].RPH,
      pIdx: item.pIdx,
      TravelerRefNumber: getPassengerTravelerRef(item.pIdx),
      groupCode: item.groupCode,
      itemCode: item.itemCode,
      amount: item.amount,
      currency: item.currency
    }))
  });
}

function calculateTaxes(fare) {
  return (
    parseFloat(fare?.taxes || 0) +
    parseFloat(fare?.surchage || 0) +
    parseFloat(fare?.fees || 0) +
    parseFloat(fare?.service_charges || 0) +
    parseFloat(fare?.ancillaries_charges || 0)
  );
}
const calculateCustomerMargin = (price, discountPercentage, marginPercentage) => {
  const total = parseFloat(price) || 0;
  const discount = (total * (parseFloat(discountPercentage) || 0)) / 100;
  const margin = (total * (parseFloat(marginPercentage) || 0)) / 100;

  // If discount is provided, return negative discount value, else return margin value
  if (discountPercentage && parseFloat(discountPercentage) > 0) {
    return -discount;
  }
  customerMarginAmt.value = margin;
  return margin;
};
const calculateFareMargin = (basePrice, marginAmount, marginType, amountType) => {
  const price = parseFloat(basePrice) || 0;
  let margin = 0;

  if (marginType === "discount") {
    if (amountType === "percent") {
      margin = -((price * (parseFloat(marginAmount) || 0)) / 100);
    } else {
      margin = -(parseFloat(marginAmount) || 0);
    }
  } else if (marginType === "markup") {
    // Margin can be percent or amount
    if (amountType === "percent") {
      margin = (price * (parseFloat(marginAmount) || 0)) / 100;
    } else {
      margin = parseFloat(marginAmount) || 0;
    }
  }
  return margin;
};


const marginPerFlight = computed(() => {
  const flightCount = flightData?.value?.leg?.flights?.length || 0;
  if (!flightCount) return 0;
  return (savedMarginTotal.value / flightCount) || 0;
});
function calculateTotalFare(fare) {
  // 3️⃣ Airline margin (markup/discount according to API)
  const airlineMargin = parseFloat(
    calculateFareMargin(
      fare.base_price,
      fare.margin_amount,
      fare.margin_type,
      fare.amount_type
    )
  );
  // 4️⃣ Taxes + Fees + Service Charges + Ancillaries
  const taxes =
    parseFloat(fare.surchage || 0) +
    parseFloat(fare.taxes || 0) +
    parseFloat(fare.fees || 0) +
    parseFloat(fare.service_charges || 0) +
    parseFloat(fare.ancillaries_charges || 0);

  // 5️⃣ The main billable fare
  const billable =
    parseFloat(fare.base_price || 0) +
    taxes +
    airlineMargin * passengerCount.value;
  return billable;
}

function calculateGrandTotal() {
  // A payment must always use the amount permanently locked from its checkout quote.
  if (paymentMoney.value) {
    baseAmount.value = paymentMoney.value.amount;
    amount.value = paymentMoney.value.amount;
    currency.value = paymentMoney.value.currency;

    return amount.value;
  }

  let total = 0;

  flightData.value?.leg?.flights?.forEach((flightItem, flightIndex) => {
    flightItem?.fares?.forEach(fare => {
      if (selectedFares.value?.includes?.(fare.ref_id)) {
        total += calculateTotalFare(fare);
      }
    });
  });

  // Base amount is the real payable total (without payment-gateway adjustments).
  const computedBase =
    total +
    savedMarginTotal.value +
    parseFloat(bookingDetails?.value?.[0]?.add_ones_amount || 0) +
    extraServicesTotal.value +
    totalSeatsCost.value;

  baseAmount.value = computedBase;

  // AbhiPay card adds 3% on top of the base amount.
  amount.value = paymentMethod.value === "abhipay" ? computedBase * 1.03 : computedBase;
  return amount.value;
}

const getPassengerExtraBaggage = (pIdx, travelerType) => {
  return selectedAncillariesList.filter(x =>
    x.pIdx === pIdx &&
    x.groupCode.toLowerCase().includes("bag") &&   // XBAG matches
    x.type?.toUpperCase() === travelerType.toUpperCase()
  )
}

function fetchAncillaries() {
  // Hakimi test bookings do not expose AT-style ancillary services.
  if (String(flight_provider || '').toLowerCase() === 'hakimi') {
    return;
  }

  store.dispatch("flight/" + FETCH_ANCILLARIES, {
    bookingId: bookingDetails?.value?.[0]?.id || booking_id,
    flight_provider: flight_provider,
  });
}

function parseData(data) {
  try {
    return JSON.parse(data);
  } catch (e) {
    console.error("Failed to parse data:", e);
    return [];
  }
}

const printBooking = () => window.print();
const downloadPDF = () => {
  const element = document.getElementById("print-section");
  html2pdf().from(element).set({
    margin: 5,
    filename: `booking_${booking_id}.pdf`,
    html2canvas: { scale: 2, useCORS: true },
    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
  }).save();
};
// Add this computed property
const allPassengersHaveSeats = computed(() => {
  if (!passengers.value?.length) return false;

  // Check each passenger has a seat selected for each segment
  for (let pIdx = 0; pIdx < passengers.value.length; pIdx++) {
    const travelerRef = getPassengerTravelerRef(pIdx);
    // Check if passenger has seat in every segment
    const hasSeatInAllSegments = processedSeatMapData.value.every(segment => {
      const segmentRPH = segment.FlightSegmentInfo['@attributes'].RPH;
      const key = `${segmentRPH}-${travelerRef}`;
      return selectedSeats.value[key] !== undefined;
    });

    if (!hasSeatInAllSegments) return false;
  }
  return true;
});


// Lifecycle
onMounted(async () => {
  if (!user.value) await authStore.fetchUser();
  payment.value = route.query.payment;
  bookingSource = route.query.booking_source;
  flight_provider = route.query.flight_provider || route.query.provider || null;
  booking_id = route.query.booking_id;
  pnr = route.query.pnr;
  await Promise.all([fetchAgent(), fetchAgentLedger(), fetchBookingDetails(), fetchCustomerMarginValues(),
    fetchNomodCharge(),
  ]);
  void pollAtPnr();
});
// Payment methods

// Flight data
const outboundFlight = ref({
  route: 'Dubai to Jeddah',
  date: 'Tue, 17 Mar, 2026',
  departure: '19:30',
  departureCode: 'DXB',
  arrival: '21:55',
  arrivalCode: 'JED',
  duration: '3h 25m',
  stops: 'Non Stop',
  flightCode: 'XY - 510',
})

const returnFlight = ref({
  route: 'Jeddah to Dubai',
  date: 'Tue, 31 Mar, 2026',
  departure: '14:55',
  departureCode: 'JED',
  arrival: '21:55',
  arrivalCode: 'DXB',
  duration: '6h 0m',
  stops: '1 Stop',
  flightCode: 'XY - 10 & XY - 209',
})



function proceedToPayment() {
  if (!selectedMethod.value) return
  showPaymentModal.value = true
}

function completePayment() {
  isProcessing.value = true
  // Simulate payment processing
  setTimeout(() => {
    isProcessing.value = false
    showPaymentModal.value = false
    alert(`Payment of ${currency.value} ${formatAmount(amount.value)} via ${selectedMethod.value.name} completed successfully!`)
  }, 2000)
}



// Initialize with first payment method selected
const paymentModalTitle = computed(() => {
  const titles = {
    paypal: 'Bank Transfer Payment',
    bank: 'Abhi Pay Transfer',
    hbl: 'HBL Card Payment',
    abhipay: 'Abhipay Card Payment',
    wallet: 'Wallet Payment',
  }
  return titles[selectedMethod.value?.id] || 'Payment Confirmation'
})

const paymentModalDescription = computed(() => {
  const descriptions = {
    paypal: 'Complete your bank transfer payment',
    bank: 'Proceed with Abhi Pay transfer',
    hbl: 'Enter your HBL card details',
    abhipay: 'Complete Abhipay payment',
    wallet: 'Confirm wallet payment',
  }
  return descriptions[selectedMethod.value?.id] || 'Confirm your payment details'
})
</script>

<style scoped>

:deep(*) {
  font-family: inherit;
}

/* Smooth transitions */
.transition-all {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Payment method hover effect */
.hover\:shadow-sm {
  transition: box-shadow 0.3s ease;
}

.at-inline-spinner {
  display: inline-block;
  width: 1rem;
  height: 1rem;
  margin-right: 0.5rem;
  vertical-align: -0.125em;
  border: 2px solid rgba(255, 255, 255, 0.38);
  border-top-color: #ffffff;
  border-radius: 9999px;
  animation: at-inline-spin 0.7s linear infinite;
}

@keyframes at-inline-spin {
  to {
    transform: rotate(360deg);
  }
}

/* Scrollbar styling */
::-webkit-scrollbar {
  width: 8px;
}

::-webkit-scrollbar-track {
  background: #f1f5f9;
  border-radius: 10px;
}

::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 10px;
}

::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}
</style>
