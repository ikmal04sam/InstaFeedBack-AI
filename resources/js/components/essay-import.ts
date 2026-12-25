export async function readEssay(file: File) {
    if (file.size > 5 * 1024 * 1024) throw new Error('Choose a file smaller than 5 MB.');
    const extension = file.name.split('.').pop()?.toLowerCase();
    let text = '';
    if (extension === 'txt') text = await file.text();
    else if (extension === 'docx') {
        const reader = await import('mammoth/mammoth.browser.min.js');
        text = (await reader.extractRawText({ arrayBuffer: await file.arrayBuffer() })).value;
    } else if (extension === 'pdf') {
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
            }
        } finally {
            await task.destroy();
        }
    } else throw new Error('Choose a TXT, DOCX or PDF file.');
    text = text.trim();
    if (!text) throw new Error('No readable text found. For scans, paste the text manually.');
    if (text.length > 15000) throw new Error('This file exceeds 15,000 characters. Choose a shorter extract.');
    return text;
}
