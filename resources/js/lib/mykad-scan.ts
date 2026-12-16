import type { PSM } from 'tesseract.js';
import workerUrl from 'tesseract.js/dist/worker.min.js?url';
import coreUrl from 'tesseract.js-core/tesseract-core-lstm.wasm.js?url';
import {
    icIn,
    icLookArea,
    linesTopToBottom,
    readMyKadText,
} from '@/lib/mykad-text';
import type { MyKadReading } from '@/lib/mykad-text';

// The phone could not open the file (for example an HEIC photo on a computer browser).
export class PhotoNotOpened extends Error {
    override name = 'PhotoNotOpened';
}

// Reads an IC photo entirely in the browser: the worker, the engine and the English data are served by KPJaya
// itself (public/vendor/tesseract/eng.traineddata.gz is @tesseract.js-data/eng 1.0.0, 4.0.0_best_int), the
// photo is never uploaded or stored, and the library is loaded only when the patient taps the scan button.
export async function scanMyKad(
    photo: Blob,
    onProgress: (percent: number) => void,
): Promise<MyKadReading> {
    const image = await prepare(photo);
    const { createWorker } = await import('tesseract.js');
    const absolute = (url: string) => new URL(url, window.location.href).href;
    const worker = await createWorker('eng', 1, {
        workerPath: absolute(workerUrl),
        corePath: absolute(coreUrl),
        langPath: absolute('/vendor/tesseract'),
        logger: (message) => {
            if (message.status === 'recognizing text') {
                onProgress(Math.round(message.progress * 100));
            }
        },
    });

    try {
        // Sparse-text mode finds the IC number beside the chip, which the page mode skipped on a real card.
        await worker.setParameters({
            tessedit_pageseg_mode: '11' as unknown as PSM,
        });
        const { data } = await worker.recognize(image, {}, { blocks: true });
        const lines = (data.blocks ?? []).flatMap((block) =>
            block.paragraphs.flatMap((paragraph) => paragraph.lines),
        );

        const reading = readMyKadText(
            lines.length > 0 ? linesTopToBottom(lines, image.width) : data.text,
        );
        const area = reading.identifierValue
            ? null
            : icLookArea(lines, image.width, image.height);

        if (area) {
            // Look again at just that area, twice the size, allowing only digits and dashes.
            await worker.setParameters({
                tessedit_char_whitelist: '0123456789-',
            });
            const { data: digits } = await worker.recognize(crop(image, area));
            reading.identifierValue =
                digits.text.split('\n').map(icIn).find(Boolean) ??
                icIn(digits.text.replace(/\s+/g, ''));
        }

        return reading;
    } finally {
        await worker.terminate();
    }
}

// About 2400 px on the long side: big phone photos shrink and small ones grow, so the letters are tall enough to
// read. No colour filter; on a real card a grey and contrast filter hid the IC number.
async function prepare(photo: Blob): Promise<HTMLCanvasElement> {
    let bitmap: ImageBitmap;

    try {
        bitmap = await createImageBitmap(photo);
    } catch {
        throw new PhotoNotOpened();
    }

    const scale = 2400 / Math.max(bitmap.width, bitmap.height);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas
        .getContext('2d')!
        .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    return canvas;
}

function crop(
    image: HTMLCanvasElement,
    area: { x0: number; y0: number; x1: number; y1: number },
): HTMLCanvasElement {
    const width = area.x1 - area.x0;
    const height = area.y1 - area.y0;
    const scale = Math.min(2, 2400 / width);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    canvas
        .getContext('2d')!
        .drawImage(
            image,
            area.x0,
            area.y0,
            width,
            height,
            0,
            0,
            canvas.width,
            canvas.height,
        );

    return canvas;
}
