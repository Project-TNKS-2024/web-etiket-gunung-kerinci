<aside class="left-sidebar">
   <!-- Sidebar scroll-->
   <div class="">
      <div class="brand-logo d-flex align-items-center justify-content-between">
         <a href="{{route('homepage.beranda')}}" class="text-nowrap logo-img">
            <img src="{{asset('assets/icon/tnks.png')}}" width="180" alt="" /><span>TNKS Admin</span>
         </a>
         <div class="close-btn d-xl-none d-block sidebartoggler cursor-pointer" id="sidebarCollapse">
            <i class="ti ti-x fs-8"></i>
         </div>
      </div>
      <!-- Sidebar navigation-->
      <nav class="sidebar-nav scroll-sidebar" data-simplebar="">
         <ul id="sidebarnav">
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.dashboard')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-gauge-high"></i>
                  </span>
                  <span class="hide-menu">Dashboard</span>
               </a>
            </li>

            <li class="nav-small-cap"><span class="hide-menu">Keselamatan Pendaki</span></li>
            <li class="sidebar-item">
               <a class="sidebar-link {{ request()->routeIs('admin.posts.*') ? 'active' : '' }}" href="{{ route('admin.posts.index') }}">
                  <span><i class="fa-solid fa-map-location-dot"></i></span>
                  <span class="hide-menu">Pos Jalur</span>
               </a>
            </li>
            <li class="sidebar-item">
               <a class="sidebar-link {{ request()->routeIs('admin.emergency.*') ? 'active' : '' }}" href="{{ route('admin.emergency.index') }}">
                  <span><i class="fa-solid fa-triangle-exclamation"></i></span><span class="hide-menu">Peringatan Dini Bahaya</span>
               </a>
            </li>
            <li class="sidebar-item">
               <a class="sidebar-link {{ request()->routeIs('admin.sos.*') ? 'active' : '' }}" href="{{ route('admin.sos.index') }}">
                  <span><i class="fa-solid fa-life-ring"></i></span><span class="hide-menu">SOS dan Chat</span>
               </a>
            </li>
            <li class="sidebar-item">
               <a class="sidebar-link {{ request()->routeIs('admin.monitoring.*') ? 'active' : '' }}" href="{{ route('admin.monitoring.index') }}">
                  <span><i class="fa-solid fa-location-crosshairs"></i></span><span class="hide-menu">Pemantauan Langsung</span>
               </a>
            </li>

            <li class="nav-small-cap">
               <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
               <span class="hide-menu">Destinasi</span>
            </li>
            @foreach ($DataDestinasi as $itemDestinasi)
            @canDestinasi($itemDestinasi->id)
            <li class="sidebar-item">
               <a class="sidebar-link has-arrow" data-bs-toggle="collapse" href="#collapseDestinasi{{$itemDestinasi->id}}" role="button" aria-expanded="false" aria-controls="collapseDestinasi{{$itemDestinasi->id}}">
                  <span>
                     <i class="fa-solid fa-mountain-sun"></i>
                  </span>
                  <span class="hide-menu">{{$itemDestinasi->nama}}</span>
               </a>
               <div class="collapse lis-collapse-destinasi" id="collapseDestinasi{{$itemDestinasi->id}}">
                  <ul class="list-unstyled">
                     @can('view-destinasi')
                     <li class="sidebar-item">
                        <a class="sidebar-link" href="{{ route('admin.destinasi.detail', ['id' => $itemDestinasi->id]) }}" aria-expanded="false">
                           <span>
                              <i class="fa-solid fa-map"></i>
                           </span>
                           <span class="hide-menu">Kelola Destinasi</span>
                        </a>
                     </li>
                     @endcan
                     @can('view-tiket')
                     <li class="sidebar-item">
                        <a class="sidebar-link" href="{{route('admin.destinasi.tiket', ['id' => $itemDestinasi->id])}}" aria-expanded="false">
                           <span>
                              <i class="fa-solid fa-ticket"></i>
                           </span>
                           <span class="hide-menu">Kelola Tiket</span>
                        </a>
                     </li>
                     @endcan
                     @can('view-booking')
                     <li class="sidebar-item">
                        <a class="sidebar-link" href="{{ route('admin.destinasi.booking', ['id' => $itemDestinasi->id]) }}" aria-expanded="false">
                           <span>
                              <i class="fa-solid fa-tachograph-digital"></i>
                           </span>
                           <span class="hide-menu">Data Booking</span>
                        </a>
                     </li>
                     @endcan

                  </ul>
               </div>
            </li>
            @endCanDestinasi
            @endforeach


            <li class="nav-small-cap">
               <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
               <span class="hide-menu">Rekapitulasi</span>
            </li>

            @can('view-rekap-pendapatan')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.rekap.pendapatan')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Rekap Pendapatan</span>
               </a>
            </li>
            @endcan

            @can('view-rekap-pengunjung')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.rekap.pengunjung')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Rekap Pengunjung</span>
               </a>
            </li>
            @endcan


            <li class="nav-small-cap">
               <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
               <span class="hide-menu">Master Data</span>
            </li>
            @can('master-view-destinasi')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{ route('admin.master.destinasi') }}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Data Destinasi</span>
               </a>
            </li>
            @endcan
            @can('master-view-akunpengunjung')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{ route('admin.master.pengunjung')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Akun Pengunjung</span>
               </a>
            </li>
            @endcan
            @can('master-view-admin')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admins.akun.index')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Akun Admin</span>
               </a>
            </li>
            @endcan
            @can('master-view-roles')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('roles.index')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-file-lines"></i>
                  </span>
                  <span class="hide-menu">Kelola Role</span>
               </a>
            </li>
            @endcan

            <!-- <li class="nav-small-cap">
               <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
               <span class="hide-menu">Traking</span>
            </li>
            <li class="sidebar-item">
               <a class="sidebar-link" href="#" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-chart-line"></i>
                  </span>
                  <span class="hide-menu">Climber Tracking</span>
               </a>
            </li> -->

            <li class="nav-small-cap">
               <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
               <span class="hide-menu">Fitur</span>
            </li>
            @can('scan-tiket')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.fitur.scanTiket')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-expand"></i>
                  </span>
                  <span class="hide-menu">Scan Tiket</span>
               </a>
            </li>
            @endcan

            @can('view-log')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.fitur.log')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-bug"></i>
                  </span>
                  <span class="hide-menu">Log Laravel</span>
               </a>
            </li>
            @endcan

            @can('view-kalender')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.fitur.kalender')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-calendar-xmark"></i>
                  </span>
                  <span class="hide-menu">Kalender</span>
               </a>
            </li>
            @endcan


            <hr>
            @can('view-setting')
            <li class="sidebar-item">
               <a class="sidebar-link" href="{{route('admin.setting')}}" aria-expanded="false">
                  <span>
                     <i class="fa-solid fa-gear"></i>
                  </span>
                  <span class="hide-menu">Pengaturan</span>
               </a>
            </li>
            @endcan
         </ul>

      </nav>
      <!-- End Sidebar navigation -->
   </div>


   <!-- End Sidebar scroll-->
</aside>
