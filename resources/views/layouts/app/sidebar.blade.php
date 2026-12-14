<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <!-- Logo routes to home to prevent route errors if 'dashboard' is strictly prefixed -->
                <x-app-logo :sidebar="true" href="/" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">

                    @if(auth()->user()->isAdmin())
                        <flux:sidebar.item icon="home" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="folder" :href="route('admin.projects')" :current="request()->routeIs('admin.projects')" wire:navigate>
                            {{ __('Projects') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="rectangle-stack" :href="route('admin.nomination-categories')" :current="request()->routeIs('admin.nomination-categories')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="rectangle-stack" :href="route('admin.nominations')" :current="request()->routeIs('admin.nominations')" wire:navigate>
                            {{ __('Nominations') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="inbox-stack" :href="route('admin.token-packages')" :current="request()->routeIs('admin.token-packages')" wire:navigate>
                            {{ __('Packages') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="wallet" :href="route('admin.wallets')" :current="request()->routeIs('admin.wallets')" wire:navigate>
                            {{ __('Wallets') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="arrow-trending-up" :href="route('admin.votes')" :current="request()->routeIs('admin.votes')" wire:navigate>
                            {{ __('Votes') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="arrow-up-tray" :href="route('admin.payouts')" :current="request()->routeIs('admin.payouts')" wire:navigate>
                            {{ __('payouts') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="arrow-path" :href="route('admin.reset-data')" :current="request()->routeIs('admin.reset-data')" wire:navigate>
                            {{ __('Reset Data') }}
                        </flux:sidebar.item>

                    @elseif(auth()->user()->isStaff())
                        <flux:sidebar.item icon="home" :href="route('staff.dashboard')" :current="request()->routeIs('staff.dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="rectangle-stack" href="/staff/nomination-categories" :current="request()->is('staff/nomination-categories')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="users" href="/staff/nominations" :current="request()->is('staff/nominations')" wire:navigate>
                            {{ __('Nominees') }}
                        </flux:sidebar.item>

                    @elseif(auth()->user()->isNominee())
                        <flux:sidebar.item icon="home" :href="route('nominee.dashboard')" :current="request()->routeIs('nominee.dashboard')" wire:navigate>
                            {{ __('My Campaign') }}
                        </flux:sidebar.item>

                    @elseif(auth()->user()->isVoter())
                        <flux:sidebar.item icon="home" :href="route('voter.dashboard')" :current="request()->routeIs('voter.dashboard')" wire:navigate>
                            {{ __('Voting Hub') }}
                        </flux:sidebar.item>
                    @endif

                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
