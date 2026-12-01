            {{-- Card 1: Product Details --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Product Details</h2>
                        <p class="text-xs text-muted mt-0.5">Naming, brand, category, model, branch, pricing and status.</p>
                    </div>
                </div>

                <div class="p-6 grid gap-5 sm:grid-cols-2">
                    {{-- Product Name --}}
                    <div class="sm:col-span-2">
                        <label for="name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Product Name
                        </label>
                        <input type="text"
                               id="name"
                               name="name"
                               x-model="details.name"
                               placeholder="Leave blank to use brand + model"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('name') border-danger @enderror">
                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Brand --}}
                    <div>
                        <label for="brand_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Brand<span class="text-danger ml-0.5">*</span>
                        </label>
                        <select id="brand_id" name="brand_id" x-model="details.brandId" required
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('brand_id') border-danger @enderror">
                            <option value="">Select Brand</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
                            @endforeach
                        </select>
                        @error('brand_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Category --}}
                    <div>
                        <label for="category_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Category
                        </label>
                        <select id="category_id" name="category_id" x-model="details.categoryId"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('category_id') border-danger @enderror">
                            <option value="">Select Category</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Model --}}
                    <div>
                        <label for="model" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Model<span class="text-danger ml-0.5">*</span>
                        </label>
                        <input type="text"
                               id="model"
                               name="model"
                               x-model="details.model"
                               required
                               placeholder="e.g. A2890, SM-S928B"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('model') border-danger @enderror">
                        @error('model')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Assigned Branch --}}
                    @isset($locations)
                    <div>
                        <label for="location_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Assigned Branch
                        </label>
                        <select id="location_id" name="location_id" x-model="details.locationId"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('location_id') border-danger @enderror">
                            <option value="">Select Branch</option>
                            @foreach($locations as $location)
                                <option value="{{ $location->id }}">{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @error('location_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    @endisset

                    {{-- Purchase Price --}}
                    <div>
                        <label for="purchase_price" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Buying Price (৳)
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-bold text-muted">৳</span>
                            <input type="number"
                                   id="purchase_price"
                                   name="purchase_price"
                                   x-model="details.purchasePrice"
                                   step="0.01"
                                   min="0"
                                   placeholder="0.00"
                                   class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('purchase_price') border-danger @enderror">
                        </div>
                        @error('purchase_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Sale Price --}}
                    <div>
                        <label for="sale_price" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Selling Price (৳)
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-bold text-muted">৳</span>
                            <input type="number"
                                   id="sale_price"
                                   name="sale_price"
                                   x-model="details.salePrice"
                                   step="0.01"
                                   min="0"
                                   placeholder="0.00"
                                   class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('sale_price') border-danger @enderror">
                        </div>
                        @error('sale_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Status Toggle --}}
                    <div>
                        <span class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Status
                        </span>
                        <input type="hidden" name="status" :value="details.status">
                        <button type="button"
                                role="switch"
                                :aria-checked="(details.status === 'active').toString()"
                                @click="toggleStatus()"
                                class="flex w-full items-center justify-between rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-semibold text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer">
                            <span x-text="statusLabel">Active</span>
                            <span class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                                  :class="details.status === 'active' ? 'bg-success' : 'bg-line'">
                                <span class="inline-block size-5 rounded-full bg-surface shadow-sm transition-transform"
                                      :class="details.status === 'active' ? 'translate-x-5' : 'translate-x-0.5'"></span>
                            </span>
                        </button>
                        @error('status')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Photo or URL (beside Status) --}}
                    @include('products._photo-field', ['existingPhotos' => $existingPhotos ?? []])

                    {{-- Note --}}
                    <div class="sm:col-span-2">
                        <div class="flex items-center justify-between mb-2">
                            <label for="note" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                                Note
                            </label>
                            <span class="text-[11px] text-muted">Optional</span>
                        </div>
                        <textarea id="note"
                                  name="note"
                                  x-model="details.note"
                                  rows="3"
                                  placeholder="Additional product details, warranty info, or packaging notes..."
                                  class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-y @error('note') border-danger @enderror"></textarea>
                        @error('note')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Card 2: Variant Specifications --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="sparkles" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Variant Specifications</h2>
                        <p class="text-xs text-muted mt-0.5">Each variant card is one storage and color. Scan or type its IMEI 1 and IMEI 2. Every variant adds one unit to stock.</p>
                    </div>
                </div>

                <div class="p-6 space-y-4">
                    @error('variants')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror

                    <template x-for="(variant, index) in variants" :key="variant.key">
                        <div x-show="index === 0" class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-4">
                            <div class="flex items-center justify-between gap-3">
                                <span class="inline-flex items-center gap-2 text-sm font-bold text-ink">
                                    <span class="flex size-7 items-center justify-center rounded-lg bg-brand-500/10 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20" x-text="variants.length - index">1</span>
                                    <span>Variant <span x-text="variants.length - index">1</span></span>
                                </span>
                                <button type="button"
                                        x-show="variants.length > 1"
                                        x-cloak
                                        @click="removeVariant(index)"
                                        class="btn-scale inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-danger hover:bg-danger/10 transition-colors cursor-pointer">
                                    <x-svg.trash-bin class="size-3.5" />
                                    <span>Remove</span>
                                </button>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                {{-- Storage --}}
                                <div>
                                    <label :for="'variant-' + index + '-storage'" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                        Storage
                                    </label>
                                    <input type="text"
                                           :id="'variant-' + index + '-storage'"
                                           :name="'variants[' + index + '][storage]'"
                                           x-model="variant.storage"
                                           placeholder="e.g. 256GB"
                                           :class="serverError(index, 'storage') ? 'border-danger' : 'border-line'"
                                           class="w-full rounded-xl border bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                    <p x-show="serverError(index, 'storage')" x-cloak x-text="serverError(index, 'storage')" class="mt-1.5 text-xs font-medium text-danger"></p>
                                </div>

                                {{-- Color --}}
                                <div>
                                    <label :for="'variant-' + index + '-color'" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                        Color
                                    </label>
                                    <input type="text"
                                           :id="'variant-' + index + '-color'"
                                           :name="'variants[' + index + '][color]'"
                                           x-model="variant.color"
                                           placeholder="e.g. Black"
                                           :class="serverError(index, 'color') ? 'border-danger' : 'border-line'"
                                           class="w-full rounded-xl border bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                    <p x-show="serverError(index, 'color')" x-cloak x-text="serverError(index, 'color')" class="mt-1.5 text-xs font-medium text-danger"></p>
                                </div>

                                {{-- IMEI 1 with scanner button --}}
                                <div>
                                    <label :for="'variant-' + index + '-imei_1'" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                        IMEI 1
                                    </label>
                                    <div class="relative">
                                        <input type="text"
                                               :id="'variant-' + index + '-imei_1'"
                                               :name="'variants[' + index + '][imei_1]'"
                                               x-model="variant.imei_1"
                                               :data-variant-index="index"
                                               data-imei-field="imei_1"
                                               @keydown.enter.prevent="advanceFrom(index, 'imei_1')"
                                               inputmode="numeric"
                                               placeholder="Scan or type IMEI 1"
                                               :class="isArmed(index, 'imei_1') ? 'border-warning ring-3 ring-warning/30' : (serverError(index, 'imei_1') ? 'border-danger' : 'border-line')"
                                               class="w-full rounded-xl border bg-surface py-2.5 pl-3.5 pr-12 text-sm font-mono text-ink placeholder:font-sans placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                        <button type="button"
                                                @click="activateScan(index, 'imei_1')"
                                                :class="isArmed(index, 'imei_1') ? 'bg-warning text-on-brand' : 'bg-soft text-brand-500 hover:bg-line'"
                                                class="btn-scale absolute right-2 top-1/2 -translate-y-1/2 inline-flex size-8 items-center justify-center rounded-lg shadow-2xs transition-colors cursor-pointer"
                                                title="Scan IMEI 1"
                                                aria-label="Scan IMEI 1">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                                <path d="M4 5v14M8 5v14M12 5v14M16 5v14M20 5v14"/>
                                            </svg>
                                        </button>
                                    </div>
                                    <p x-show="isArmed(index, 'imei_1')" x-cloak class="mt-1.5 text-xs font-medium text-warning">Scanning… scan the IMEI 1 barcode now.</p>
                                    <p x-show="serverError(index, 'imei_1')" x-cloak x-text="serverError(index, 'imei_1')" class="mt-1.5 text-xs font-medium text-danger"></p>
                                </div>

                                {{-- IMEI 2 with scanner button --}}
                                <div>
                                    <label :for="'variant-' + index + '-imei_2'" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                        IMEI 2
                                    </label>
                                    <div class="relative">
                                        <input type="text"
                                               :id="'variant-' + index + '-imei_2'"
                                               :name="'variants[' + index + '][imei_2]'"
                                               x-model="variant.imei_2"
                                               :data-variant-index="index"
                                               data-imei-field="imei_2"
                                               @keydown.enter.prevent="advanceFrom(index, 'imei_2')"
                                               inputmode="numeric"
                                               placeholder="Scan or type IMEI 2"
                                               :class="isArmed(index, 'imei_2') ? 'border-warning ring-3 ring-warning/30' : (serverError(index, 'imei_2') ? 'border-danger' : 'border-line')"
                                               class="w-full rounded-xl border bg-surface py-2.5 pl-3.5 pr-12 text-sm font-mono text-ink placeholder:font-sans placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                        <button type="button"
                                                @click="activateScan(index, 'imei_2')"
                                                :class="isArmed(index, 'imei_2') ? 'bg-warning text-on-brand' : 'bg-soft text-brand-500 hover:bg-line'"
                                                class="btn-scale absolute right-2 top-1/2 -translate-y-1/2 inline-flex size-8 items-center justify-center rounded-lg shadow-2xs transition-colors cursor-pointer"
                                                title="Scan IMEI 2"
                                                aria-label="Scan IMEI 2">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                                <path d="M4 5v14M8 5v14M12 5v14M16 5v14M20 5v14"/>
                                            </svg>
                                        </button>
                                    </div>
                                    <p x-show="isArmed(index, 'imei_2')" x-cloak class="mt-1.5 text-xs font-medium text-warning">Scanning… scan the IMEI 2 barcode now.</p>
                                    <p x-show="serverError(index, 'imei_2')" x-cloak x-text="serverError(index, 'imei_2')" class="mt-1.5 text-xs font-medium text-danger"></p>
                                </div>
                            </div>

                            <p x-show="clientIssue(index)" x-cloak x-text="clientIssue(index)" class="text-xs font-medium text-danger"></p>
                        </div>
                    </template>

                    <button type="button"
                            @click="addVariant()"
                            class="btn-scale flex w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-brand-500/40 bg-brand-500/5 px-4 py-3 text-sm font-semibold text-brand-500 hover:bg-brand-500/10 transition-colors cursor-pointer">
                        <x-icon name="plus" class="size-4" />
                        <span>Add More</span>
                    </button>
                </div>

                {{-- Form Footer Action Bar --}}
                <div class="border-t border-line px-6 py-4 bg-canvas/30 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3">
                    <a href="{{ $cancelUrl }}"
                       class="btn-scale inline-flex items-center justify-center rounded-xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft transition-colors">
                        Cancel
                    </a>
                    <button type="submit"
                            class="btn-scale inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 text-on-brand shadow-sm hover:bg-brand-600 px-6 py-2.5 text-sm font-semibold transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>{{ $submitLabel }}</span>
                    </button>
                </div>
            </div>

            <input type="hidden" name="unit" value="Pcs">
