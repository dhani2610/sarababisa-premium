<header id="header" class="header sticky-top main-layout-setting">
    <div class="branding d-flex align-items-cente">

        <div class="container position-relative d-flex align-items-center justify-content-between">
            <a href="{{ url('/') }}" class="logo d-flex align-items-center">
                <!-- Uncomment the line below if you also wish to use an image logo -->
                {{-- <img src="portal/assets/img/logo.webp" alt=""> --}}
                <h1 class="sitename">{{ $kepala_toko_setting->nama_portal ?? $kepala_toko_setting->nama_toko }}</h1>
            </a>

            <nav id="navmenu" class="navmenu">
                <ul>
                    <li><a href="{{ url('/') }}" class="active">Beranda</a></li>
                    {{-- <li>
                        <a href="https://wa.me/{{ $kepala_toko_setting->nomor_hp_toko }}" class="active"
                            target="_blank">
                            Kontak
                        </a>
                    </li> --}}

                    @if(isset($current_cabang) && !empty($current_cabang->id))
                    <li><a href="{{ url('/login') }}?cabang_id={{ $current_cabang->id }}" class="active">Login</a></li>
                @else
                    <li><a href="{{ url('/login') }}" class="active">Login</a></li>
                @endif
                    <li><a id="installApp" style="display:none;" class="active">Install App</a></li>
                    <li><a href="{{ url('install-app-ios') }}" style="" class="active">Install App IOS</a></li>

                </ul>
                <i class="mobile-nav-toggle d-xl-none bi bi-list"></i>
            </nav>

        </div>

    </div>

</header>
