@props(['user' => null])

@php
  $user = $user ?? auth()->user();
  $currentPath = request()->path();
  $isDashboard = request()->routeIs('dashboard') || request()->is('dashboard') || $currentPath === 'dashboard' || $currentPath === '';
@endphp

<header {{ $attributes->merge(['class' => ($isDashboard ? 'enter mv-down ' : '') . 'flex flex-wrap sm:flex-nowrap items-center gap-2.5 sm:gap-3']) }} @if($isDashboard) style="--i:2" @endif>
  {{-- Mobile sidebar button --}}
  <button @click="typeof sidebar !== 'undefined' ? (sidebar = true) : $store.sidebar.toggleMobileOpen()"
          class="grid size-11 shrink-0 place-items-center rounded-full bg-surface text-muted shadow-card transition-[transform,background-color] duration-200 hover:text-ink active:scale-[0.97] lg:hidden cursor-pointer"
          aria-label="Open menu">
    <x-icon name="menu" class="size-5" />
  </button>

  {{-- Desktop sidebar collapse/expand button --}}
  <button type="button"
          @click="$store.sidebar.toggleExpanded()"
          :aria-expanded="$store.sidebar.isExpanded"
          :title="$store.sidebar.isExpanded ? 'Collapse sidebar' : 'Expand sidebar'"
          aria-label="Toggle sidebar"
          class="hidden lg:grid size-11 shrink-0 place-items-center rounded-full bg-surface text-muted shadow-card transition-[transform,color,background-color] duration-200 hover:text-ink active:scale-[0.97] cursor-pointer">
    <x-icon name="panel-left" class="size-5 transition-colors duration-200" ::class="!$store.sidebar.isExpanded && 'text-brand-500'" />
  </button>

  @php
    $hideGlobalSearch = $user && method_exists($user, 'isFieldRepresentative') && $user->isFieldRepresentative();
  @endphp

  @unless($hideGlobalSearch)
    {{-- Search pill --}}
    <form method="GET" action="{{ route('products.index') }}" class="order-last w-full sm:order-none sm:w-full sm:max-w-xs min-w-0">
      <label class="flex h-10 sm:h-11 w-full items-center gap-2.5 sm:gap-3 rounded-full bg-surface px-3.5 sm:px-4 text-muted shadow-card transition-shadow focus-within:ring-2 focus-within:ring-brand-500/20 cursor-text">
        <x-icon name="search" class="size-4.5 shrink-0 text-muted" />
        <input type="search"
               name="search"
               value="{{ request()->routeIs('products.index') ? request('search') : '' }}"
               placeholder="Search products, IMEIs... (Enter)"
               class="w-full min-w-0 bg-transparent text-sm text-ink outline-none placeholder:text-muted">
      </label>
    </form>
  @endunless

  <div class="ml-auto flex items-center gap-2.5 sm:gap-3">
    {{-- Dark mode toggle --}}
    <button @click="$store.theme.toggle($event)"
            class="grid size-11 place-items-center rounded-full bg-surface text-muted shadow-card transition-[transform,background-color] duration-200 hover:text-ink active:scale-[0.97]"
            aria-label="Toggle theme">
      <span x-show="!$store.theme.dark && $store.theme.resolvedTheme !== 'dark'"><x-icon name="moon" class="size-5" /></span>
      <span x-show="$store.theme.dark || $store.theme.resolvedTheme === 'dark'" x-cloak><x-icon name="sun" class="size-5 text-warning" /></span>
    </button>

    {{-- Notification bell (real notifications) --}}
    <x-header.notification-dropdown />

    {{-- Profile dropdown --}}
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
      <button @click="open = !open"
              class="flex items-center gap-2 rounded-full bg-surface p-1.5 pr-3 shadow-card transition-[transform,box-shadow,background-color] duration-200 hover:shadow-md active:scale-[0.97]">
        @if ($user && method_exists($user, 'avatarUrl') && $user->avatarUrl())
          <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="size-8 rounded-full object-cover">
        @else
          <div class="grid size-8 place-items-center rounded-full bg-brand-500 text-xs font-bold text-on-brand uppercase">
            {{ substr($user?->name ?? 'A', 0, 1) }}
          </div>
        @endif
        <span class="hidden sm:inline text-xs font-semibold text-ink max-w-[100px] truncate">{{ $user?->name ?? 'Admin' }}</span>
        <x-icon name="chevron" class="size-3.5 text-muted transition-transform duration-200" ::class="open && 'rotate-180'" />
      </button>

      <div x-show="open" x-cloak
           x-transition:enter="transition duration-300 ease-[cubic-bezier(.16,1,.3,1)]"
           x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
           x-transition:enter-end="opacity-100 scale-100 translate-y-0"
           x-transition:leave="transition duration-150 ease-in"
           x-transition:leave-start="opacity-100 scale-100"
           x-transition:leave-end="opacity-0 scale-95"
           class="absolute right-0 z-50 mt-2 w-52 origin-top-right rounded-2xl border border-line bg-surface p-2 shadow-card">
        <div class="px-3 py-2 border-b border-line mb-1">
          <p class="text-sm font-semibold text-ink truncate">{{ $user?->name ?? 'Admin' }}</p>
          <p class="text-xs text-muted truncate">{{ $user?->email ?? 'admin@erp.local' }}</p>
        </div>

        <a href="{{ Route::has('profile.edit') ? route('profile.edit') : '#' }}"
           class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-muted transition-colors hover:bg-soft hover:text-ink">
          <x-icon name="drivers" class="size-4" /> Profile
        </a>

        @php
          $settingsRoute = Route::has('settings.index') ? route('settings.index') : (Route::has('admin.settings.index') ? route('admin.settings.index') : null);
        @endphp

        @if ($settingsRoute)
          <a href="{{ $settingsRoute }}"
             class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-muted transition-colors hover:bg-soft hover:text-ink">
            <x-icon name="settings" class="size-4" /> Settings
          </a>
          <a href="{{ $settingsRoute }}?tab=theme"
             class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-muted transition-colors hover:bg-soft hover:text-ink">
            <x-icon name="palette" class="size-4 text-brand-500" />
            <span class="flex-1">Choose Theme</span>
            <span class="size-2 rounded-full bg-brand-500"></span>
          </a>
        @endif

        <div class="border-t border-line my-1 pt-1">
          <form method="POST" action="{{ Route::has('logout') ? route('logout') : '#' }}">
            @csrf
            <button type="submit"
                    class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm text-danger transition-colors hover:bg-danger/10">
              <x-icon name="logout" class="size-4" /> Log Out
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</header>
