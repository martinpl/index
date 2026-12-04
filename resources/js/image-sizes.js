/**
 * Resizes the images chosen in a file dropzone to the registered image sizes in the browser while they upload, and sends the resized
 * images to the Livewire component once it stored their image (see `App\Concerns\ReceivesImageSizes`). The server checks them, and
 * resizes the image itself a little later to the sizes it did not get, like when the browser cannot encode the image's format.
 *
 * @param {Array<{key: string, width: number|null, height: number|null, crop: boolean}>} sizes
 * @param {string[]} types The MIME types of the images to resize.
 */
export function imageSizes(sizes, types) {
    return {
        /** The resized images of each chosen image, keyed by the name and size of its upload, like `beach.jpg|52811`. */
        resizing: new Map(),

        /** The keys of the images of each upload in progress, oldest first, as Livewire uploads them in turn. */
        batches: [],

        /** Images are resized one at a time, to keep the memory of a large batch of photos in check. */
        resizingQueue: Promise.resolve(),

        /** Resized images are sent one image at a time, as they go through the same property. */
        sendingQueue: Promise.resolve(),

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

                if (!resized || !(key in stored)) {
                    continue;
                }

                this.sendingQueue = this.sendingQueue
                    .then(async () => {
                        const images = await resized;

                        if (images.length) {
                            await new Promise((resolve, reject) => {
                                this.$wire.$uploadMultiple("resized", images, resolve, reject, () => {}, reject, false);
                            });
                        }

                        await this.$wire.storeSizes(key);
                    })
                    // The server resizes the sizes it did not get.
                    .catch(() => {});
            }
        },
    };
}

/**
 * The image resized to each of the sizes it is larger than, as files named after the size in the format of the image, leaving out
 * the sizes the browser cannot encode the image's format for.
 *
 * @param {File} file
 * @param {Array<{key: string, width: number|null, height: number|null, crop: boolean}>} sizes
 * @returns {Promise<File[]>}
 */
async function resizeImage(file, sizes) {
    const bitmap = await decode(file);
    const extension = file.name.split(".").pop();
    const images = [];

    try {
        for (const size of sizes) {
            const target = dimensions(size, bitmap.width, bitmap.height);

            if (!target) {
                continue;
            }

            const blob = await draw(bitmap, size.crop, target, file.type);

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
 * Draw the image at the given dimensions, cropped to their aspect ratio around its centre when cropping, and encode it.
 *
 * @param {ImageBitmap} bitmap
 * @param {boolean} crop
 * @param {{width: number, height: number}} target
 * @param {string} type
 * @returns {Promise<Blob|null>}
 */
async function draw(bitmap, crop, target, type) {
    let area = [0, 0, bitmap.width, bitmap.height];

    if (crop) {
        const scale = Math.max(target.width / bitmap.width, target.height / bitmap.height);
        const width = target.width / scale;
        const height = target.height / scale;
        area = [(bitmap.width - width) / 2, (bitmap.height - height) / 2, width, height];
    }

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
