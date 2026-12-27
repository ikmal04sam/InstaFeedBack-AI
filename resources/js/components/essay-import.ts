export async function readEssay(file: File) {
    if (!file.size || !file.name.includes('.')) throw new Error('Choose a non-empty TXT, DOCX or PDF file.');
    if (file.size > 5 * 1024 * 1024) throw new Error('Choose a file smaller than 5 MB.');
    const extension = file.name.split('.').pop()?.toLowerCase();
    let text = '';
    const prefix = new Uint8Array(await file.slice(0, 5).arrayBuffer());
    const signature = String.fromCharCode(...prefix);
    if (extension === 'txt') {
        if (file.size > 60004) throw new Error('This file is too large. Choose a shorter extract.');
        text = new TextDecoder('utf-8', { fatal: true }).decode(await file.arrayBuffer());
    } else if (extension === 'docx') {
        if (!signature.startsWith('PK\x03\x04')) throw new Error('Choose a valid DOCX document.');
        const reader = await import('mammoth/mammoth.browser.min.js');
        text = (await reader.extractRawText({ arrayBuffer: await file.arrayBuffer() })).value;
    } else if (extension === 'pdf') {
        if (signature !== '%PDF-') throw new Error('Choose a valid PDF document.');
        const pdf = await import('pdfjs-dist/legacy/build/pdf.mjs');
        pdf.GlobalWorkerOptions.workerSrc = (await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')).default;
        const task = pdf.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false });
        try {
            const document = await task.promise;
            if (document.numPages > 30) throw new Error('Choose a PDF with at most 30 pages.');
            for (let i = 1; i <= document.numPages; i++) {
                const page = await document.getPage(i);
                const content = await page.getTextContent();
                text += content.items.map((item) => ('str' in item ? item.str + (item.hasEOL ? '\n' : '') : '')).join('') + '\n';
                if (text.trim().length > 15000) throw new Error('This file exceeds 15,000 characters. Choose a shorter extract.');
            }
        } finally {
            await task.destroy();
        }
    } else throw new Error('Choose a TXT, DOCX or PDF file.');
    text = text.trim();
    if (!/\p{L}/u.test(text) || /[\p{Cc}]/u.test(text.replace(/[\t\n\r\f]/g, '')))
        throw new Error('No readable essay text found. Paste the text manually.');
    if (text.length > 15000) throw new Error('This file exceeds 15,000 characters. Choose a shorter extract.');
    return text;
}
