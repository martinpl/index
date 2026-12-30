/** The focus point of images without one, their centre. */
const CENTRE = { x: 50, y: 50 };

/**
 * Resizes the images chosen in a file dropzone to the registered image sizes in the browser while they upload, and sends the resized
 * images to the Livewire component once it stored their image (see `App\Concerns\ReceivesImageSizes`), as well as the cropped sizes
 * of images cropped again around their focus point once the component set it. The server checks them, and resizes the image itself
 * a little later to the sizes it did not get, like when the browser cannot encode the image's format.
 *
 * Images larger than the maximum size are shrunk to it before they upload, so the full image is never sent. The server shrinks
 * the ones the browser cannot.
 *
 * @param {Array<{key: string, width: number|null, height: number|null, crop: boolean}>} sizes
 * @param {string[]} types The MIME types of the images to resize.
 * @param {number|null} maxSize The longest side images are shrunk to, or null to upload them as they are.
 */
export function imageSizes(sizes, types, maxSize = null) {
    return {
        /** The number of choices of files whose images are being shrunk, which upload once they are. */
        shrinking: 0,

        /** The resized images of each chosen image, keyed by the name and size of its upload, like `beach.jpg|52811`. */
        resizing: new Map(),

        /** The keys of the images of each upload in progress, oldest first, as Livewire uploads them in turn. */
        batches: [],

        /** Images are resized one at a time, to keep the memory of a large batch of photos in check. */
        resizingQueue: Promise.resolve(),

        /** Resized images are sent one image at a time, as they go through the same property. */
        sendingQueue: Promise.resolve(),

        /**
         * Hold back the files chosen in the dropzone's file input until their images are shrunk, then choose the shrunk ones instead,
         * so everything listening to the input, like Livewire, only gets these. Needs to listen while the event is captured.
         *
         * @param {Event} event
         */
        shrink(event) {
            const input = event.target;

            if (!maxSize || event.detail?.shrunk || !(input instanceof HTMLInputElement) || input.type !== "file") {
                return;
            }

            const files = [...input.files];

            if (!files.some((file) => types.includes(file.type))) {
                return;
            }

            event.stopImmediatePropagation();
            this.shrinking++;

            this.resizingQueue = this.resizingQueue
                .then(async () => {
                    const chosen = new DataTransfer();

                    for (const file of files) {
                        chosen.items.add(types.includes(file.type) ? await shrinkImage(file, maxSize) : file);
                    }

                    if (input.isConnected) {
                        input.files = chosen.files;
                        input.dispatchEvent(new CustomEvent("change", { bubbles: true, detail: { shrunk: true } }));
                    }
                })
                .catch(() => {})
                .finally(() => this.shrinking--);
        },

        /**
         * Start resizing the images chosen in the dropzone's file input.
         *
         * @param {Event} event
         */
        resize(event) {
            const input = event.target;

            if (!(input instanceof HTMLInputElement) || input.type !== "file" || !input.files?.length) {
                return;
            }

            const batch = [];

            for (const file of input.files) {
                if (!types.includes(file.type)) {
                    continue;
                }

                const key = `${file.name}|${file.size}`;
                const resized = this.resizingQueue.then(() => resizeImage(file, sizes));

                // A failed image only skips its own sizes, which the server resizes.
                this.resizingQueue = resized.catch(() => {});
                this.resizing.set(key, resized);
                batch.push(key);
            }

            this.batches.push(batch);
        },

        /**
         * Send the resized images of the oldest upload once it is stored, or forget them when it failed.
         */
        send(failed = false) {
            const batch = this.batches.shift() ?? [];
            const stored = failed ? {} : (this.$wire.resizing ?? {});

            for (const key of batch) {
                const resized = this.resizing.get(key);
                this.resizing.delete(key);

                if (resized && key in stored) {
                    this.sendSizes(key, resized, CENTRE);
                }
            }
        },

        /**
         * Remove the uploaded files the component stored, taking them out of its property, from the list of the file upload holding
         * the input. The file upload keeps them otherwise, as it only removes files it saw in the property.
         *
         * @param {HTMLInputElement} input
         */
        forgetStored(input) {
            const upload = window.Alpine.$data(input);
            const isStored = (file) => file.status === "ready" && !file.tmp && !file.existing;

            upload.files.filter((file) => isStored(file) && file.blob).forEach((file) => URL.revokeObjectURL(file.url));
            upload.files = upload.files.filter((file) => !isStored(file));
        },

        /**
         * Crop the image again to the cropped sizes around its focus point, once the component set it, and send them.
         *
         * @param {{componentId: string, key: string, url: string, name: string, type: string, focus: {x: number, y: number}}} image
         */
        crop({ componentId, key, url, name, type, focus }) {
            if (componentId !== this.$wire.$id) {
                return;
            }

            const cropped = this.resizingQueue.then(async () => {
                const response = await fetch(url);

                if (!response.ok) {
                    throw new Error(`The image could not be loaded: ${response.status}`);
                }

                const file = new File([await response.blob()], name, { type });

                return resizeImage(file, sizes.filter((size) => size.crop), focus);
            });

            this.resizingQueue = cropped.catch(() => {});
            this.sendSizes(key, cropped, focus);
        },

        /**
         * Send the resized images of the image once they are resized, cropped around the given focus point.
         *
         * @param {string} key
         * @param {Promise<File[]>} resized
         * @param {{x: number, y: number}} focus
         */
        sendSizes(key, resized, focus) {
            this.sendingQueue = this.sendingQueue
                .then(async () => {
                    const images = await resized;

                    if (images.length) {
                        await new Promise((resolve, reject) => {
                            this.$wire.$uploadMultiple("resized", images, resolve, reject, () => {}, reject, false);
                        });
                    }

                    await this.$wire.storeSizes(key, focus);
                })
                // The server resizes the sizes it did not get.
                .catch(() => {});
        },
    };
}

/**
 * The image shrunk to fit in the maximum size, in its format, or the image itself when it is not larger, or the browser cannot
 * decode or encode it.
 *
 * @param {File} file
 * @param {number} maxSize
 * @returns {Promise<File>}
 */
export async function shrinkImage(file, maxSize) {
    try {
        const bitmap = await decode(file);

        try {
            const target = dimensions({ width: maxSize, height: maxSize, crop: false }, bitmap.width, bitmap.height);
            const blob = target ? await draw(bitmap, null, target, file.type) : null;

            return blob?.type === file.type ? new File([blob], file.name, { type: file.type, lastModified: file.lastModified }) : file;
        } finally {
            bitmap.close();
        }
    } catch {
        return file;
    }
}

/**
 * The image resized to each of the sizes it is larger than, as files named after the size in the format of the image, cropped around
 * the focus point for cropped sizes, leaving out the sizes the browser cannot encode the image's format for.
 *
 * @param {File} file
 * @param {Array<{key: string, width: number|null, height: number|null, crop: boolean}>} sizes
 * @param {{x: number, y: number}} focus
 * @returns {Promise<File[]>}
 */
async function resizeImage(file, sizes, focus = CENTRE) {
    const bitmap = await decode(file);
    const extension = file.name.split(".").pop();
    const images = [];

    try {
        for (const size of sizes) {
            const target = dimensions(size, bitmap.width, bitmap.height);

            if (!target) {
                continue;
            }

            const blob = await draw(bitmap, size.crop ? cropArea(target, bitmap.width, bitmap.height, focus) : null, target, file.type);

            // Browsers encode the formats they cannot as PNG instead, like Safari for WebP.
            if (blob?.type === file.type) {
                images.push(new File([blob], `${size.key}.${extension}`, { type: file.type }));
            }
        }
    } finally {
        bitmap.close();
    }

    return images;
}

/**
 * Decode the image, turned the way its EXIF orientation shows it.
 *
 * @param {File} file
 * @returns {Promise<ImageBitmap>}
 */
async function decode(file) {
    try {
        return await createImageBitmap(file, { imageOrientation: "from-image" });
    } catch {
        // Browsers that do not know the option turn images by their orientation anyway.
        return await createImageBitmap(file);
    }
}

/**
 * The dimensions the image is resized to for the size, like `App\Foundation\ImageSizes::resize()`, scaled down to fit in it, or to
 * cover it when cropped, or null when the image is not larger than the size, as images are never scaled up.
 *
 * @param {{width: number|null, height: number|null, crop: boolean}} size
 * @param {number} width
 * @param {number} height
 * @returns {{width: number, height: number}|null}
 */
export function dimensions(size, width, height) {
    let target;

    if (size.crop) {
        target = {
            width: Math.max(1, Math.min(size.width ?? width, width)),
            height: Math.max(1, Math.min(size.height ?? height, height)),
        };
    } else {
        const scale = Math.min((size.width ?? Infinity) / width, (size.height ?? Infinity) / height, 1);
        target = { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
    }

    return target.width === width && target.height === height ? null : target;
}

/**
 * The area of the image a cropped size keeps, like `App\Foundation\ImageSizes::cropArea()`, the largest one of the aspect ratio of
 * the dimensions it is resized to that fits in the image, centred on the focus point as far as the image allows.
 *
 * @param {{width: number, height: number}} target
 * @param {number} width
 * @param {number} height
 * @param {{x: number, y: number}} focus The point of the image to keep in view, in percents of its width and height.
 * @returns {number[]} The `x`, `y`, `width` and `height` of the area.
 */
export function cropArea(target, width, height, focus) {
    const scale = Math.max(target.width / width, target.height / height);
    const areaWidth = Math.max(1, Math.min(width, Math.round(target.width / scale)));
    const areaHeight = Math.max(1, Math.min(height, Math.round(target.height / scale)));

    return [
        Math.round(Math.min(Math.max((width * focus.x) / 100 - areaWidth / 2, 0), width - areaWidth)),
        Math.round(Math.min(Math.max((height * focus.y) / 100 - areaHeight / 2, 0), height - areaHeight)),
        areaWidth,
        areaHeight,
    ];
}

/**
 * Draw the area of the image at the given dimensions, the whole image unless cropped, and encode it.
 *
 * @param {ImageBitmap} bitmap
 * @param {number[]|null} area
 * @param {{width: number, height: number}} target
 * @param {string} type
 * @returns {Promise<Blob|null>}
 */
async function draw(bitmap, area, target, type) {
    area ??= [0, 0, bitmap.width, bitmap.height];

    // Halve the image a step at a time, as scaling it down at once skips pixels and looks jagged.
    let source = bitmap;
    let [width, height] = [area[2], area[3]];

    while (width / 2 >= target.width && height / 2 >= target.height) {
        [width, height] = [Math.round(width / 2), Math.round(height / 2)];
        source = paint(source, area, width, height);
        area = [0, 0, width, height];
    }

    const canvas = paint(source, area, target.width, target.height);

    if (canvas.convertToBlob) {
        return canvas.convertToBlob({ type, quality: 0.82 });
    }

    return new Promise((resolve) => canvas.toBlob(resolve, type, 0.82));
}

/**
 * A canvas of the given dimensions with the area of the source drawn on it.
 *
 * @param {CanvasImageSource} source
 * @param {number[]} area
 * @param {number} width
 * @param {number} height
 * @returns {OffscreenCanvas|HTMLCanvasElement}
 */
function paint(source, area, width, height) {
    const canvas = typeof OffscreenCanvas === "function" ? new OffscreenCanvas(width, height) : Object.assign(document.createElement("canvas"), { width, height });
    const context = canvas.getContext("2d");
    context.imageSmoothingQuality = "high";
    context.drawImage(source, ...area, 0, 0, width, height);

    return canvas;
}
