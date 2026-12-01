@php
    $photoUrlsOld = array_values(array_filter((array) old('photo_urls', []), fn ($url) => is_string($url) && $url !== ''));
    $existingPhotos = collect($existingPhotos ?? []);
@endphp

<div x-data="productPhotoField(@js($photoUrlsOld))" class="space-y-5">
    <div>
        <div class="flex items-center justify-between gap-3 mb-1">
            <label for="photos" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                Upload Photo or URL
            </label>
        </div>
        <p class="text-[11px] text-muted mb-2">Optional — JPG, PNG, WEBP, SVG up to 5 MB each, or paste image URLs</p>

        <input type="file"
               id="photos"
               name="photos[]"
               multiple
               accept=".jpg,.jpeg,.png,.webp,.svg"
               @change="previewFiles($event)"
               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2 text-xs sm:text-sm text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink hover:file:bg-line cursor-pointer shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('photos.*') border-danger @enderror">
        @error('photos.*')
            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
        @enderror

        <div x-show="filePreviews.length > 0" x-cloak class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4">
            <template x-for="preview in filePreviews" :key="preview.key">
                <figure class="w-20">
                    <img :src="preview.url" :alt="preview.name" class="size-20 rounded-xl object-cover border border-line bg-soft">
                    <figcaption class="mt-1 truncate text-[11px] text-muted" x-text="preview.name"></figcaption>
                </figure>
            </template>
        </div>
    </div>

    <div>
        <span class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
            Image URLs
        </span>

        <div class="space-y-2">
            <template x-for="(row, index) in urls" :key="row.key">
                <div class="flex items-center gap-2">
                    <input type="url"
                           name="photo_urls[]"
                           x-model="row.value"
                           placeholder="https://..."
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('photo_urls.*') border-danger @enderror">
                    <button type="button"
                            x-show="urls.length > 1"
                            x-cloak
                            @click="removeUrl(index)"
                            class="btn-scale inline-flex size-9 shrink-0 items-center justify-center rounded-xl text-danger hover:bg-danger/10 transition-colors cursor-pointer"
                            title="Remove URL"
                            aria-label="Remove URL">
                        <x-svg.trash-bin class="size-4" />
                    </button>
                </div>
            </template>
        </div>

        @error('photo_urls.*')
            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
        @enderror

        <button type="button"
                @click="addUrl()"
                class="btn-scale mt-2 inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-brand-500 hover:bg-brand-500/10 transition-colors cursor-pointer">
            <x-icon name="plus" class="size-3.5" />
            <span>Add another URL</span>
        </button>

        <div x-show="urlPreviews.length > 0" x-cloak class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4">
            <template x-for="preview in urlPreviews" :key="preview.key">
                <figure class="w-20">
                    <img x-show="!isUrlFailed(preview.src)"
                         :src="preview.src"
                         alt="Preview of image URL"
                         x-on:error="markUrlFailed(preview.src)"
                         class="size-20 rounded-xl object-cover border border-line bg-soft">
                    <p x-show="isUrlFailed(preview.src)" x-cloak class="flex size-20 items-center justify-center rounded-xl border border-danger/30 bg-danger/5 p-2 text-center text-[11px] font-medium text-danger">Could not load this image</p>
                </figure>
            </template>
        </div>
    </div>

    @if ($existingPhotos->isNotEmpty())
        <div>
            <span class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                Saved Photos
            </span>
            <div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
                @foreach ($existingPhotos as $existingPhoto)
                    <img src="{{ $existingPhoto->display_url }}"
                         alt="Saved product photo"
                         loading="lazy"
                         class="size-20 rounded-xl object-cover border border-line bg-soft">
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
function productPhotoField(initialUrls) {
    const initial = Array.isArray(initialUrls) && initialUrls.length ? initialUrls : [''];
    const isHttpUrl = (value) => {
        try {
            const url = new URL(value);

            return url.protocol === 'http:' || url.protocol === 'https:';
        } catch {
            return false;
        }
    };

    return {
        urls: initial.map((value, index) => ({ key: index, value: String(value ?? '') })),
        nextKey: initial.length,
        filePreviews: [],
        failedUrls: [],

        previewFiles(event) {
            this.filePreviews.forEach((preview) => URL.revokeObjectURL(preview.url));
            this.filePreviews = Array.from(event.target.files ?? []).map((file, index) => ({
                key: index,
                name: file.name,
                url: URL.createObjectURL(file),
            }));
        },

        addUrl() {
            this.urls.push({ key: this.nextKey++, value: '' });
        },

        removeUrl(index) {
            if (this.urls.length > 1) {
                this.urls.splice(index, 1);
            }
        },

        get urlPreviews() {
            return this.urls
                .map((row) => ({ key: row.key, src: row.value.trim() }))
                .filter((preview) => isHttpUrl(preview.src));
        },

        markUrlFailed(src) {
            if (!this.failedUrls.includes(src)) {
                this.failedUrls.push(src);
            }
        },

        isUrlFailed(src) {
            return this.failedUrls.includes(src);
        },
    };
}
</script>
