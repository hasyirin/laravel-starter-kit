@use(App\Domain\Shared\Actor\Enums\Act)
@use(App\Domain\Shared\Common\Enums\Feature)
@use(App\Domain\User\Enums\UserStatus)
@use(App\Domain\User\Support\Impersonation)
@use(App\Domain\User\Support\Preferences)
@use(Illuminate\Support\Js)

<flux:main container>
    <div class="space-y-8">
        <x-breadcrumbs :items="$this->breadcrumbs" />

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="flex min-w-0 items-center gap-4">
                <flux:avatar size="lg" :name="$user->name" :initials="$user->initials" />

                <div class="min-w-0 wrap-anywhere">
                    <div class="flex items-center gap-2">
                        <flux:heading size="xl" class="mb-0!">{{ $user->name }}</flux:heading>

                        @if($user->status === UserStatus::Deactivated)
                            <flux:badge size="sm" :color="$user->status->color()">{{ $user->status->label() }}</flux:badge>
                        @endif
                    </div>

                    <flux:subheading>{{ $this->subheading }}</flux:subheading>
                </div>
            </div>

            <div class="flex flex-col gap-2 not-has-[*]:hidden sm:ms-auto sm:flex-row">
                @if(Impersonation::allows(auth()->user(), $user))
                    <flux:button
                        icon="user-circle"
                        data-test="impersonate-button"
                        wire:click="$dispatchTo('pages.internal.controls.user.impersonate-modal', 'show', { id: {{ $user->id }} })"
                    >
                        {{ __('user/users.impersonation.action') }}
                    </flux:button>
                @endif

                @can('update', [$user, 'status'])
                    @unless(Impersonation::targetsSelf(auth()->user(), $user))
                        @if($user->status === UserStatus::Deactivated)
                            <flux:button
                                icon="check-circle"
                                data-test="activate-button"
                                wire:click="$dispatchTo('pages.internal.controls.user.status-modal', 'show')"
                            >
                                {{ __('user/users.activation.action') }}
                            </flux:button>
                        @else
                            <flux:button
                                icon="no-symbol"
                                data-test="deactivate-button"
                                wire:click="$dispatchTo('pages.internal.controls.user.status-modal', 'show')"
                            >
                                {{ __('user/users.deactivation.action') }}
                            </flux:button>
                        @endif
                    @endunless
                @endcan
            </div>
        </div>

        @if($user->status === UserStatus::Deactivated)
            @php($deactivation = $user->action(Act::Deactivate))

            <div data-test="deactivation" class="rounded-xl border border-red-200 bg-red-50 dark:border-red-400/40 dark:bg-red-500/10">
                <div class="flex items-center gap-2 border-b border-red-200 px-6 py-4 dark:border-red-400/25">
                    <flux:icon.no-symbol variant="mini" class="text-red-600 dark:text-red-400" />

                    <span class="font-semibold text-red-700 dark:text-red-300">{{ __('user/users.deactivation.title') }}</span>
                </div>

                <div class="[&_dt]:text-red-700 dark:[&_dt]:text-red-300 grid gap-6 px-6 py-4 sm:grid-cols-2">
                    @if($deactivation !== null)
                        <x-entry :label="__('common/acts.deactivate.by')">
                            {{ $deactivation->actor_name }}

                            @if(filled($deactivation->position_name))
                                <span class="text-zinc-500 dark:text-zinc-400">{{ $deactivation->position_name }}</span>
                            @endif
                        </x-entry>
                    @endif

                    <x-entry :label="__('user/users.deactivation.deactivated_at')">{{ Preferences::current()->datetime($user->deactivated_at) }}</x-entry>

                    <x-entry :label="__('user/users.deactivation.reason')" class="sm:col-span-2">
                        <span class="whitespace-pre-line">{{ $user->deactivation_reason }}</span>
                    </x-entry>
                </div>
            </div>
        @endif

        @include('livewire.pages.internal.controls.user.partials.details', ['submit' => __('common/buttons.update'), 'back' => $this->backUrl])

        <livewire:pages.internal.controls.user.tabs :$user />
    </div>

    @if(Impersonation::allows(auth()->user(), $user))
        <livewire:pages.internal.controls.user.impersonate-modal :parent="$this->parent()" />
    @endif

    @can('update', [$user, 'status'])
        @unless(Impersonation::targetsSelf(auth()->user(), $user))
            <livewire:pages.internal.controls.user.status-modal :$user />
        @endunless
    @endcan

    @can('update', $user)
        @if(Feature::EmailVerification->enabled() && ! $user->hasVerifiedEmail())
            <flux:modal name="verify-email" class="max-w-md">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('user/users.verify.heading') }}</flux:heading>

                        <flux:subheading>{{ __('user/users.verify.description', ['email' => $user->email]) }}</flux:subheading>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:justify-end" data-form-buttons>
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                        </flux:modal.close>

                        <flux:button variant="primary" wire:click="verifyEmail({{ Js::from($user->email) }})">{{ __('common/buttons.confirm') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endif

        @if(Feature::PhoneVerification->enabled() && $user->phone !== null && ! $user->hasVerifiedPhone())
            <flux:modal name="verify-phone" class="max-w-md">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('user/users.verify_phone.heading') }}</flux:heading>

                        <flux:subheading>{{ __('user/users.verify_phone.description', ['phone' => $user->phone]) }}</flux:subheading>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:justify-end" data-form-buttons>
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                        </flux:modal.close>

                        <flux:button variant="primary" wire:click="verifyPhone({{ Js::from($user->phone) }})">{{ __('common/buttons.confirm') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endif
    @endcan

    @if(Feature::TwoFactorAuthentication->enabled() && $user->hasEnabledTwoFactorAuthentication() && $this->twoFactorResettable())
        <flux:modal name="reset-two-factor" class="max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('user/users.two_factor.heading', ['name' => $user->name]) }}</flux:heading>

                    <flux:subheading>{{ __('user/users.two_factor.description') }}</flux:subheading>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:justify-end" data-form-buttons>
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                    </flux:modal.close>

                    <flux:button variant="danger" wire:click="resetTwoFactor">{{ __('user/users.two_factor.reset') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</flux:main>
