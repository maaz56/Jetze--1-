<footer class="w-full bg-[#0f2a4d] text-white antialiased">
    <div class="site-width pb-8 pt-10 sm:pt-14">

      <!-- Brand, contact and socials -->
      <div class="flex flex-col gap-8 border-b border-white/10 pb-8 lg:flex-row lg:items-center lg:justify-between">
        <div class="max-w-md">
          <div class="inline-block rounded-xl bg-white px-4 py-2.5">
            <img src="/assets/logo.png" class="h-11 w-auto object-contain" alt="Jetze Logo" />
          </div>
          <p class="mt-4 text-base leading-relaxed text-white/70">
            Flights, hotels and holidays — all in one place.
          </p>
        </div>

        <div class="flex flex-col gap-6 sm:flex-row sm:flex-wrap sm:items-center sm:gap-10">
          <a href="mailto:support@jetze.pk" class="group">
            <span class="block text-xs font-bold uppercase tracking-widest text-white/50">Email us</span>
            <span class="mt-1 block text-xl font-extrabold group-hover:text-amber-300">support@jetze.pk</span>
          </a>
          <a href="tel:+923007690691" class="group">
            <span class="block text-xs font-bold uppercase tracking-widest text-white/50">UAN</span>
            <span class="mt-1 block text-xl font-extrabold group-hover:text-amber-300">(+92) 300 7690691</span>
          </a>
          <div class="flex items-center gap-2.5">
            @foreach (['TikTok' => ['https://www.tiktok.com/@@user8107574618184', 'tiktok'], 'Facebook' => ['https://www.facebook.com/share/1CDZXjBz3Y/', 'fb'], 'Instagram' => ['https://www.instagram.com/jetze.pk', 'instagram'], 'YouTube' => ['#', 'yt']] as $name => [$href, $icon])
              <a href="{{ str_replace('@@', '@', $href) }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $name }}" class="flex h-11 w-11 items-center justify-center rounded-full bg-white transition-transform hover:-translate-y-1">
                <img src="/assets/{{ $icon }}.png" alt="" class="h-5 w-5 object-contain">
              </a>
            @endforeach
          </div>
        </div>
      </div>

      <!-- Offices and licence check -->
      <div class="grid gap-8 py-8 sm:grid-cols-2 xl:grid-cols-[repeat(3,minmax(0,1fr))_auto]">
        @foreach ([
          ['Head Office', 'Lahore, Pakistan', 'Office 305, 3rd Floor, Big City Plaza, Liberty Roundabout, Gulberg III, Lahore.', '+92 300 7690691'],
          ['Regional Office', 'Dubai, UAE', 'Office 14, 1st Floor, DNI Bldg, Opp Deira City Centre, Port Saeed, Dubai.', '+971 54 5299909'],
          ['Regional Office', 'Manila, Philippines', 'Corporate Plaza, High Street South, Makati City, Metro Manila.', '+63 908 3986939'],
        ] as [$tag, $city, $address, $phone])
        <address class="not-italic">
          <p class="text-xs font-bold uppercase tracking-widest text-amber-300">{{ $tag }}</p>
          <h3 class="mt-2 text-xl font-extrabold">{{ $city }}</h3>
          <p class="mt-2 max-w-xs text-sm leading-relaxed text-white/70">{{ $address }}</p>
          <a href="tel:{{ str_replace(' ', '', $phone) }}" class="mt-3 inline-block text-base font-bold hover:text-amber-300">
            {{ $phone }}
          </a>
        </address>
        @endforeach

        <a
          href="https://app.invest.dubai.ae/DUL/973A1265-597D-4538-9826-DBE31481AED5"
          target="_blank"
          rel="noopener noreferrer"
          aria-label="Open Dubai license verification"
          class="flex w-fit flex-col items-center self-start rounded-2xl bg-white p-4 text-center transition-transform hover:-translate-y-1"
        >
          <img src="/assets/dubai-license-qr.svg" alt="Dubai license verification QR code" class="h-28 w-28 object-contain" />
          <span class="mt-2 whitespace-nowrap text-sm font-extrabold text-slate-900">Dubai License QR</span>
          <span class="text-xs text-slate-500">Scan to verify</span>
        </a>
      </div>

      <!-- Copyright and accreditation -->
      <div class="flex flex-col items-center justify-between gap-4 border-t border-white/10 pt-6 sm:flex-row">
        <p class="text-sm text-white/60">
          © {{ date('Y') }} <strong class="font-bold text-white">Jetze</strong>. All Rights Reserved.
        </p>
        <div class="flex items-center gap-3">
          <span class="text-sm font-semibold text-white/70">IATA Accredited · DTS Licensed</span>
          <span class="flex h-12 items-center rounded-lg bg-white px-3">
            <img src="/assets/iata_logo.png" alt="IATA" class="h-8 w-auto object-contain" />
          </span>
          <span class="flex h-12 items-center rounded-lg bg-white px-3">
            <img src="/assets/dts_logo.svg" alt="DTS" class="h-9 w-auto object-contain" />
          </span>
        </div>
      </div>

    </div>
  </footer>
