{{--
    Rich text field for the HTML the ticket pages store (descriptions, diagnostics, reports):
    the self-hosted TinyMCE 5 (public/assets/libs/tinymce) on a kit field, with a short
    toolbar. The textarea keeps the field name, so the forms post the same HTML as before.
    "required" is shown on the label only: TinyMCE hides the textarea, so the browser could not
    focus it to report a missing value; the form request checks it.
    Dark mode: the oxide-dark skin and the kit surface/text colours in the content area. TinyMCE
    cannot change skins live, so a theme change saves the text and starts the editor again.
--}}
@props(['label' => null, 'name', 'value' => '', 'required' => false, 'rows' => 8, 'help' => null])

@php
    $id = $attributes->get('id', str($name)->replace(['[', ']', '.'], '_')->toString());
    $hasError = $errors->has($name);
@endphp

<x-admin.form.field :id="$id" :name="$name" :label="$label" :required="$required" :help="$help" :class="$attributes->get('class')">
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" class="admin-form-input min-h-40 py-2{{ $hasError ? ' error' : '' }}"
        @if ($hasError) aria-invalid="true" @endif
        x-data="{
            theme: null,
            start() {
                const tokens = getComputedStyle(document.documentElement);
                this.theme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
                window.tinymce?.init({
                    target: this.$el,
                    height: 320,
                    menubar: false,
                    branding: false,
                    skin: this.theme === 'dark' ? 'oxide-dark' : 'oxide',
                    content_css: this.theme === 'dark' ? 'dark' : 'default',
                    content_style: 'body { background-color: ' + tokens.getPropertyValue('--color-surface') + '; color: ' + tokens.getPropertyValue('--color-fg') + '; }',
                    plugins: 'lists link autolink paste',
                    toolbar: 'undo redo | bold italic underline | bullist numlist | link | removeformat',
                    setup: (editor) => editor.on('change input', () => editor.save()),
                });
            },
            restart(theme) {
                const editor = window.tinymce?.get(this.$el.id);
                if (! editor || theme === this.theme) {
                    return;
                }
                editor.save();
                editor.remove();
                this.start();
            },
        }"
        x-init="start()"
        @ui-theme-changed.window="restart($event.detail.theme)">{{ old($name, $value) }}</textarea>
</x-admin.form.field>

@once
    @push('scripts')
        <script src="{{ asset('assets/libs/tinymce/tinymce.min.js') }}"></script>
    @endpush
@endonce
