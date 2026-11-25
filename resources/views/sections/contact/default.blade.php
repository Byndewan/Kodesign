{{-- Kontak · Info + form --}}
@php
    $showInfo = $content['show_info'] && ($contact['email'] || $contact['phone'] || $contact['whatsapp'] || $contact['address'] || $socials);
    $showForm = $content['show_form'];
    $whatsapp = preg_replace('/[^0-9]/', '', (string) $contact['whatsapp']);
@endphp
<x-section-shell :section="$section" :style="$style">
    <div @class(['grid gap-12 lg:gap-16', 'lg:grid-cols-12' => $showInfo && $showForm])>
        <div @class(['lg:col-span-5' => $showInfo && $showForm, 'mx-auto max-w-2xl text-center' => ! $showInfo || ! $showForm])>
            <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="! ($showInfo && $showForm)" />

            @if ($showInfo)
                <dl @class(['mt-10 space-y-6', 'text-left' => ! $showForm]) data-reveal style="--d: 160ms">
                    @if ($contact['email'])
                        <div class="flex gap-4">
                            <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-fg-muted"><x-icon name="mail" /></span>
                            <div>
                                <dt class="text-sm text-fg-subtle">{{ __('site.contact.info_email') }}</dt>
                                <dd class="mt-0.5 font-medium"><a href="mailto:{{ $contact['email'] }}" class="link-underline break-all">{{ $contact['email'] }}</a></dd>
                            </div>
                        </div>
                    @endif
                    @if ($contact['phone'])
                        <div class="flex gap-4">
                            <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-fg-muted"><x-icon name="phone" /></span>
                            <div>
                                <dt class="text-sm text-fg-subtle">{{ __('site.contact.info_phone') }}</dt>
                                <dd class="mt-0.5 font-medium"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="link-underline">{{ $contact['phone'] }}</a></dd>
                            </div>
                        </div>
                    @endif
                    @if ($whatsapp)
                        <div class="flex gap-4">
                            <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-fg-muted"><x-icon name="whatsapp" /></span>
                            <div>
                                <dt class="text-sm text-fg-subtle">{{ __('site.contact.info_whatsapp') }}</dt>
                                <dd class="mt-0.5 font-medium"><a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="link-underline">{{ __('site.contact.chat_whatsapp') }}</a></dd>
                            </div>
                        </div>
                    @endif
                    @if ($contact['address'])
                        <div class="flex gap-4">
                            <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-fg-muted"><x-icon name="map-pin" /></span>
                            <div>
                                <dt class="text-sm text-fg-subtle">{{ __('site.contact.info_address') }}</dt>
                                <dd class="mt-0.5 font-medium leading-relaxed">
                                    @if ($contact['maps_url'])
                                        <a href="{{ $contact['maps_url'] }}" target="_blank" rel="noopener noreferrer" class="link-underline">{{ $contact['address'] }}</a>
                                    @else
                                        {{ $contact['address'] }}
                                    @endif
                                </dd>
                            </div>
                        </div>
                    @endif
                </dl>

                @if ($socials)
                    <div @class(['mt-10', 'text-left' => ! $showForm]) data-reveal style="--d: 220ms">
                        <p class="text-sm text-fg-subtle">{{ __('site.contact.follow') }}</p>
                        <x-social-links :links="$socials" class="mt-3" />
                    </div>
                @endif
            @endif
        </div>

        @if ($showForm)
            @php $bag = $errors->getBag('contact'); @endphp
            <div @class(['lg:col-span-7' => $showInfo, 'mx-auto w-full max-w-2xl' => ! $showInfo]) data-reveal style="--d: 120ms">
                <div class="card p-6 sm:p-8 md:p-10">
                    @if (session('contact_success'))
                        <div class="mb-8 flex gap-3 rounded-xl border border-success/30 bg-success/10 p-4 text-sm" role="status" data-live-keep>
                            <x-icon name="check-circle" class="size-5 text-success" />
                            <div>
                                <p class="font-semibold text-fg">{{ __('site.contact.success_title') }}</p>
                                <p class="mt-0.5 text-fg-muted">{{ __('site.contact.success') }}</p>
                            </div>
                        </div>
                    @elseif ($bag->any())
                        <div class="mb-8 flex gap-3 rounded-xl border border-danger/30 bg-danger/10 p-4 text-sm text-fg" role="alert">
                            <x-icon name="alert" class="size-5 text-danger" />
                            <p>{{ __('site.contact.error') }}</p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('contact.store') }}" x-data="{ sending: false, shownAt: Date.now() }" @submit="sending = true; $refs.elapsed.value = Date.now() - shownAt" novalidate class="space-y-5">
                        @csrf

                        {{-- Jebakan bot: disembunyikan total (hidden) agar autofill browser tidak mengisinya; bot tetap mengisi. --}}
                        <div hidden aria-hidden="true">
                            <label for="company_website_{{ $section->id }}">Website</label>
                            <input type="text" id="company_website_{{ $section->id }}" name="company_website" tabindex="-1" autocomplete="off">
                        </div>
                        {{-- Jebakan waktu: dihitung di browser (section ini di-cache, jadi cap waktu dari server akan basi). --}}
                        <input type="hidden" name="elapsed" x-ref="elapsed" value="">

                        <div class="grid gap-5 sm:grid-cols-2">
                            @foreach (['name' => ['text', 'name', __('site.contact.placeholder_name')], 'email' => ['email', 'email', __('site.contact.placeholder_email')]] as $field => [$type, $autocomplete, $placeholder])
                                <div>
                                    <label for="contact_{{ $field }}_{{ $section->id }}" class="mb-2 block text-sm font-medium text-fg">{{ __('site.contact.'.$field) }}</label>
                                    <input type="{{ $type }}" id="contact_{{ $field }}_{{ $section->id }}" name="{{ $field }}" value="{{ old($field) }}"
                                           autocomplete="{{ $autocomplete }}" required maxlength="{{ $field === 'email' ? 255 : 150 }}" placeholder="{{ $placeholder }}"
                                           @class(['input', 'input-error' => $bag->has($field)])
                                           @if ($bag->has($field)) aria-invalid="true" aria-describedby="contact_{{ $field }}_error_{{ $section->id }}" @endif>
                                    @if ($bag->has($field))
                                        <p id="contact_{{ $field }}_error_{{ $section->id }}" class="mt-1.5 text-sm text-danger">{{ $bag->first($field) }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            @foreach (['phone' => ['tel', 'tel', 50], 'subject' => ['text', 'off', 200]] as $field => [$type, $autocomplete, $max])
                                <div>
                                    <label for="contact_{{ $field }}_{{ $section->id }}" class="mb-2 block text-sm font-medium text-fg">
                                        {{ __('site.contact.'.$field) }} <span class="font-normal text-fg-subtle">({{ __('site.contact.optional') }})</span>
                                    </label>
                                    <input type="{{ $type }}" id="contact_{{ $field }}_{{ $section->id }}" name="{{ $field }}" value="{{ old($field) }}"
                                           autocomplete="{{ $autocomplete }}" maxlength="{{ $max }}"
                                           @class(['input', 'input-error' => $bag->has($field)])
                                           @if ($bag->has($field)) aria-invalid="true" @endif>
                                    @if ($bag->has($field))
                                        <p class="mt-1.5 text-sm text-danger">{{ $bag->first($field) }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div>
                            <label for="contact_message_{{ $section->id }}" class="mb-2 block text-sm font-medium text-fg">{{ __('site.contact.message') }}</label>
                            <textarea id="contact_message_{{ $section->id }}" name="message" rows="5" required maxlength="5000"
                                      placeholder="{{ __('site.contact.placeholder_message') }}"
                                      @class(['input resize-y', 'input-error' => $bag->has('message')])
                                      @if ($bag->has('message')) aria-invalid="true" @endif>{{ old('message') }}</textarea>
                            @if ($bag->has('message'))
                                <p class="mt-1.5 text-sm text-danger">{{ $bag->first('message') }}</p>
                            @endif
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg w-full sm:w-auto" :disabled="sending">
                            <span x-show="!sending">{{ __('site.contact.send') }}</span>
                            <span x-show="sending" x-cloak>{{ __('site.contact.sending') }}</span>
                            <x-icon name="send" class="size-4" x-show="!sending" />
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-section-shell>
