/*
 * Page body editor: Tiptap in Visual mode, CodeMirror (page-code-editor.js, loaded on demand) in HTML mode.
 * Both modes edit the same `content` string, which is deferred to Livewire `body`.
 * The pure helpers below (formatHtml, sourceForHtmlMode and the *Source toolbar helpers) are unit tested.
 */

const BLOCK_TAGS = new Set([
    'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'div', 'section', 'article', 'header',
    'footer', 'nav', 'main', 'aside', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th',
    'hr', 'pre', 'address', 'details', 'summary', 'dl', 'dt', 'dd', 'form', 'fieldset',
]);
const VOID_TAGS = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);
const INDENT = '  ';
const TAG_PATTERN = /^<(\/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s=>/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>/;
const ATTRIBUTE_PATTERN = /(\s*)([^\s=>/]+)(?:(\s*=\s*)("[^"]*"|'[^']*'|[^\s>]+))?/g;

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
}

/** Splits HTML into comment, tag and text tokens; anything that is not a well formed tag stays text. */
export function tokenizeHtml(html) {
    const tokens = [];
    let text = '';
    let index = 0;
    const flushText = () => {
        if (text !== '') tokens.push({ type: 'text', value: text });
        text = '';
    };
    while (index < html.length) {
        if (html[index] !== '<') {
            text += html[index++];
            continue;
        }
        if (html.startsWith('<!--', index)) {
            const end = html.indexOf('-->', index + 4);
            const value = end === -1 ? html.slice(index) : html.slice(index, end + 3);
            flushText();
            tokens.push({ type: 'comment', value });
            index += value.length;
            continue;
        }
        const match = TAG_PATTERN.exec(html.slice(index));
        if (!match) {
            text += html[index++];
            continue;
        }
        flushText();
        const name = match[2].toLowerCase();
        const [value, slash, rawName, attributes] = match;
        tokens.push({
            type: 'tag', value, name, rawName, attributes,
            closing: slash === '/',
            selfClosing: match[4] === '/' || VOID_TAGS.has(name),
            tail: value.slice(1 + slash.length + rawName.length + attributes.length, -1),
        });
        index += value.length;
    }
    flushText();
    return tokens;
}

/** Pretty-prints HTML: one block element per line, nested blocks indented, inline marks kept on their line. */
export function formatHtml(html) {
    const lines = [];
    let depth = 0;
    let buffer = '';
    let bufferDepth = 0;
    let bufferOwner = null;
    let ownerLength = 0;
    const indent = (level) => INDENT.repeat(Math.max(0, level));
    const flush = () => {
        if (buffer.trim() !== '') lines.push(indent(bufferDepth) + buffer.trim());
        buffer = '';
        bufferOwner = null;
    };
    const append = (value) => {
        if (buffer === '') bufferDepth = depth;
        buffer += value;
    };
    for (const token of tokenizeHtml(html)) {
        if (token.type === 'comment') {
            flush();
            lines.push(indent(depth) + token.value.trim());
            continue;
        }
        if (token.type === 'text') {
            const text = token.value.replace(/\s+/g, ' ');
            const atBlockStart = bufferOwner !== null && buffer.length === ownerLength;
            if (buffer !== '' || text.trim() !== '') append(atBlockStart ? text.trimStart() : text);
            continue;
        }
        if (!BLOCK_TAGS.has(token.name)) {
            append(token.value);
            continue;
        }
        if (token.selfClosing) {
            flush();
            lines.push(indent(depth) + token.value);
            continue;
        }
        if (!token.closing) {
            flush();
            append(token.value);
            bufferOwner = token.name;
            ownerLength = buffer.length;
            depth++;
            continue;
        }
        depth = Math.max(0, depth - 1);
        if (bufferOwner === token.name) {
            buffer = buffer.trimEnd() + token.value;
            flush();
            continue;
        }
        flush();
        lines.push(indent(depth) + token.value);
    }
    flush();
    return lines.join('\n');
}

/** True for HTML on a single line, as the visual editor produces it; hand formatted source has line breaks. */
export function isSingleLineHtml(html) {
    return !String(html).trim().includes('\n');
}

/** Equal markup apart from formatting whitespace, so a source that Tiptap merely reflowed keeps its layout. */
export function sameMarkup(first, second) {
    return formatHtml(first) === formatHtml(second);
}

/**
 * Source shown when HTML mode opens. The merchant's own layout comes back when the visual editor did not change
 * the markup since it was loaded or last left HTML mode; single-line visual output is pretty-printed; anything
 * else is shown exactly as is.
 */
export function sourceForHtmlMode(visualHtml, snapshot = null) {
    if (snapshot && snapshot.visual === visualHtml) return snapshot.source;
    return isSingleLineHtml(visualHtml) ? formatHtml(visualHtml) : visualHtml;
}

const HTML_MARKS = {
    bold: ['<strong>', '</strong>'],
    italic: ['<em>', '</em>'],
    underline: ['<u>', '</u>'],
    code: ['<code>', '</code>'],
};

const VISUAL_COMMANDS = {
    bold: 'toggleBold',
    italic: 'toggleItalic',
    underline: 'toggleUnderline',
    code: 'toggleCode',
    bulletList: 'toggleBulletList',
    orderedList: 'toggleOrderedList',
    blockquote: 'toggleBlockquote',
};

const BLOCK_FORMATS = ['p', 'h2', 'h3'];
const ALIGNMENTS = ['left', 'center', 'right'];

/** Finds the innermost p/h2/h3/h4 element around the caret in raw HTML. */
export function sourceBlockAt(text, caret) {
    const opening = /<(p|h[2-4])\b[^>]*>/gi;
    const lower = text.toLowerCase();
    let found = null;
    let match;
    while ((match = opening.exec(text)) !== null && match.index <= caret) {
        const tag = match[1].toLowerCase();
        const close = lower.indexOf(`</${tag}>`, match.index + match[0].length);
        if (close !== -1 && caret <= close) {
            found = { tag, start: match.index, openEnd: match.index + match[0].length, close, openTag: match[0] };
        }
    }
    return found;
}

export function alignmentOfTag(openTag) {
    const match = /\sclass="[^"]*\bag-align-(left|center|right)\b[^"]*"/i.exec(openTag ?? '');
    return match ? match[1] : 'left';
}

function withAlignment(openTag, alignment) {
    const token = alignment === 'center' || alignment === 'right' ? `ag-align-${alignment}` : '';
    const existing = /\sclass="([^"]*)"/i.exec(openTag);
    if (existing) {
        const classes = existing[1].split(/\s+/).filter((name) => name && !name.startsWith('ag-align-'));
        if (token) classes.push(token);
        return openTag.replace(existing[0], classes.length ? ` class="${classes.join(' ')}"` : '');
    }
    return token ? openTag.replace(/^<([a-z0-9]+)/i, `<$1 class="${token}"`) : openTag;
}

/** Wraps the selection (or a placeholder) and returns the new text with the inner text selected. */
export function wrapSource(text, start, end, before, after, placeholder = '') {
    const inner = text.slice(start, end) || placeholder;
    const next = text.slice(0, start) + before + inner + after + text.slice(end);
    const innerStart = start + before.length;
    return { text: next, start: innerStart, end: innerStart + inner.length };
}

/** Sets the alignment of the block around the caret, or wraps the selection in an aligned paragraph. */
export function alignSource(text, start, end, alignment) {
    const block = sourceBlockAt(text, start);
    if (!block) {
        return wrapSource(text, start, end, withAlignment('<p>', alignment), '</p>');
    }
    const open = withAlignment(block.openTag, alignment);
    const shift = open.length - block.openTag.length;
    return {
        text: text.slice(0, block.start) + open + text.slice(block.openEnd),
        start: start + shift,
        end: end + shift,
    };
}

/** Changes the block around the caret to p/h2/h3 (keeping its alignment), or wraps the selection. */
export function blockSource(text, start, end, tag) {
    const block = sourceBlockAt(text, start);
    if (!block) return wrapSource(text, start, end, `<${tag}>`, `</${tag}>`);
    const open = block.openTag.replace(/^<[a-z0-9]+/i, `<${tag}`);
    const closeEnd = block.close + block.tag.length + 3;
    const next = text.slice(0, block.start) + open + text.slice(block.openEnd, block.close) + `</${tag}>` + text.slice(closeEnd);
    const shift = open.length - block.openTag.length;
    return { text: next, start: start + shift, end: end + shift };
}

/** Turns each selected line into a list item. */
export function listSource(text, start, end, ordered) {
    const tag = ordered ? 'ol' : 'ul';
    const items = text.slice(start, end).split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
    const lines = (items.length ? items : ['']).map((item) => `  <li>${item}</li>`);
    const html = `<${tag}>\n${lines.join('\n')}\n</${tag}>`;
    const caret = start + `<${tag}>\n  <li>`.length;
    return {
        text: text.slice(0, start) + html + text.slice(end),
        start: items.length ? start : caret,
        end: items.length ? start + html.length : caret,
    };
}

/** Runs after the browser has applied pending display changes, so a dialog that just opened can take focus. */
function afterRender(callback) {
    if (typeof requestAnimationFrame === 'function') requestAnimationFrame(() => callback());
    else callback();
}

export function registerPageEditorComponents(Alpine) {
    const raw = (value) => (typeof Alpine.raw === 'function' ? Alpine.raw(value) : value);
    let codeModule = null;

    // The CodeMirror view lives outside Alpine's reactive state: a proxied view breaks its transactions.
    Alpine.data('agPageEditor', () => {
        let codeView = null;
        return {
            mode: 'visual',
            content: '',
            editor: null,
            disposed: false,
            active: {},
            block: 'p',
            align: 'left',
            sourceCaret: null,
            sourceSnapshot: null,
            imageDialog: false,
            imageUploading: false,
            imageFailed: false,
            imageRejected: false,
            imageTooLarge: false,
            imageProgress: 0,
            imagePreview: '',
            imageAlt: '',
            imageAltInvalid: false,
            async init() {
                this.content = this.$root.dataset.initialBody ?? '';
                this.$wire.set('body', this.content, false);
                this.$watch?.('content', () => this.syncSource());
                const { Editor, pageEditorExtensions } = await import('./page-editor-runtime.js');
                if (this.disposed) return;
                this.editor = new Editor({
                    element: this.$refs.canvas,
                    extensions: pageEditorExtensions(),
                    content: this.content,
                    editorProps: { attributes: { 'aria-labelledby': 'page-editor-label', 'aria-multiline': 'true', role: 'textbox' } },
                    onUpdate: ({ editor }) => {
                        this.content = editor.getHTML();
                        this.$wire.set('body', this.content, false);
                    },
                    onTransaction: () => this.refreshState(),
                });
                this.rememberSource(this.content);
                this.refreshState();
            },
            destroy() {
                this.disposed = true;
                raw(this.editor)?.destroy();
                codeView?.destroy();
                codeView = null;
            },
            /** Keeps the merchant's source layout while the visual editor holds the same markup. */
            rememberSource(source) {
                const visual = raw(this.editor)?.getHTML?.();
                this.sourceSnapshot = typeof visual === 'string' && sameMarkup(source, visual) ? { source, visual } : null;
            },
            refreshState() {
                const editor = raw(this.editor);
                if (!editor || this.mode !== 'visual' || typeof editor.isActive !== 'function') return;
                this.active = Object.fromEntries(Object.keys(VISUAL_COMMANDS).concat('link').map((name) => [name, editor.isActive(name)]));
                this.block = editor.isActive('heading', { level: 2 }) ? 'h2' : (editor.isActive('heading', { level: 3 }) ? 'h3' : 'p');
                this.align = editor.isActive({ textAlign: 'center' }) ? 'center' : (editor.isActive({ textAlign: 'right' }) ? 'right' : 'left');
            },
            setMode(mode) {
                if (mode !== this.mode && (mode === 'visual' || mode === 'html')) this.toggleSource();
            },
            toggleSource() {
                const editor = raw(this.editor);
                if (this.mode === 'html') {
                    // Tiptap only shows the source; when it keeps the same markup, the stored body keeps the merchant's layout.
                    const source = this.content;
                    editor.commands.setContent(source, { emitUpdate: false });
                    this.rememberSource(source);
                    this.content = this.sourceSnapshot ? source : editor.getHTML();
                    this.$wire.set('body', this.content, false);
                    this.mode = 'visual';
                    this.refreshState();
                } else {
                    this.content = sourceForHtmlMode(editor.getHTML(), this.sourceSnapshot);
                    this.$wire.set('body', this.content, false);
                    this.mode = 'html';
                    this.active = {};
                    this.sourceCaret = null;
                    this.openCodeEditor();
                }
            },
            /** Mounts CodeMirror on first use; later switches only replace its document. */
            async openCodeEditor() {
                const host = this.$refs?.code;
                if (!host) return;
                if (codeView) {
                    this.syncSource();
                    this.$nextTick?.(() => codeView?.requestMeasure());
                    return;
                }
                codeModule ??= await import('./page-code-editor.js');
                if (this.disposed || codeView) return;
                const data = this.$root.dataset;
                codeView = codeModule.createCodeEditor(host, this.content, {
                    label: data.codeLabel,
                    phrases: { 'Fold line': data.foldLine, 'Unfold line': data.unfoldLine, 'folded code': data.foldedCode, unfold: data.unfoldLine },
                    onChange: (text) => {
                        if (text === this.content) return;
                        this.content = text;
                        this.$wire.set('body', text, false);
                    },
                    onSelection: (from) => this.trackSource(from),
                });
            },
            /** Pushes source changes made outside CodeMirror (toolbar, image upload) into it. */
            syncSource(selection = null) {
                if (codeView && codeModule && this.mode === 'html') codeModule.syncCodeEditor(codeView, this.content, selection);
            },
            sourceSelection() {
                if (codeView) {
                    const { from, to } = codeView.state.selection.main;
                    return [from, to];
                }
                const caret = this.sourceCaret ?? this.content.length;
                return [caret, caret];
            },
            trackSource(start = this.sourceSelection()[0]) {
                this.sourceCaret = start;
                const block = sourceBlockAt(this.content, start);
                this.block = block && BLOCK_FORMATS.includes(block.tag) ? block.tag : 'p';
                this.align = alignmentOfTag(block?.openTag);
            },
            applySource(result) {
                this.content = result.text;
                this.sourceCaret = result.end;
                this.$wire.set('body', this.content, false);
                if (!codeView) return;
                this.syncSource({ start: result.start, end: result.end });
                codeView.focus();
            },
            format(name) {
                if (!(name in VISUAL_COMMANDS)) return;
                if (this.mode === 'html') {
                    const [start, end] = this.sourceSelection();
                    if (name in HTML_MARKS) this.applySource(wrapSource(this.content, start, end, ...HTML_MARKS[name]));
                    else if (name === 'blockquote') this.applySource(wrapSource(this.content, start, end, '<blockquote><p>', '</p></blockquote>'));
                    else this.applySource(listSource(this.content, start, end, name === 'orderedList'));
                    return;
                }
                raw(this.editor).chain().focus()[VISUAL_COMMANDS[name]]().run();
            },
            setBlock(value) {
                const format = BLOCK_FORMATS.includes(value) ? value : 'p';
                this.block = format;
                if (this.mode === 'html') {
                    const [start, end] = this.sourceSelection();
                    this.applySource(blockSource(this.content, start, end, format));
                    return;
                }
                const chain = raw(this.editor).chain().focus();
                if (format === 'p') chain.setParagraph().run();
                else chain.setHeading({ level: Number(format.slice(1)) }).run();
            },
            setAlign(alignment) {
                if (!ALIGNMENTS.includes(alignment)) return;
                this.align = alignment;
                if (this.mode === 'html') {
                    const [start, end] = this.sourceSelection();
                    this.applySource(alignSource(this.content, start, end, alignment));
                    return;
                }
                raw(this.editor).chain().focus().setPageTextAlign(alignment).run();
            },
            toggleHeading(level) {
                raw(this.editor).chain().focus().toggleHeading({ level }).run();
            },
            toggleBold() {
                this.format('bold');
            },
            toggleItalic() {
                this.format('italic');
            },
            toggleList(type) {
                this.format(type === 'ordered' ? 'orderedList' : 'bulletList');
            },
            setLink() {
                const editor = raw(this.editor);
                const current = this.mode === 'visual' ? (editor?.getAttributes?.('link')?.href ?? '') : '';
                const url = window.prompt(this.$root.dataset.linkPrompt, current);
                if (url === null || url === undefined) return;
                const href = url.trim();
                if (href === '') {
                    if (this.mode === 'visual' && current) editor.chain().focus().unsetLink().run();
                    return;
                }
                const newTab = window.confirm(this.$root.dataset.linkNewTabPrompt);
                if (this.mode === 'html') {
                    const [start, end] = this.sourceSelection();
                    const target = newTab ? ' target="_blank"' : '';
                    this.applySource(wrapSource(this.content, start, end, `<a href="${escapeHtml(href)}"${target}>`, '</a>', href));
                    return;
                }
                editor.chain().focus().setLink({ href, target: newTab ? '_blank' : null }).run();
            },
            imageInput() {
                return document.getElementById(this.$root.dataset.imageInput);
            },
            pickImage() {
                if (this.mode === 'html') this.sourceCaret = this.sourceSelection()[0];
                this.imageInput()?.click();
            },
            /** Shows the dialog with a local preview of the chosen file. */
            openImageDialog(file) {
                this.releaseImagePreview();
                if (file && typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
                    this.imagePreview = URL.createObjectURL(file);
                }
                this.imageDialog = true;
                this.imageFailed = false;
                this.imageRejected = false;
                this.imageTooLarge = false;
                this.imageProgress = 0;
                this.imageAlt = '';
                this.imageAltInvalid = false;
                this.$nextTick(() => afterRender(() => this.$refs.imageAlt?.focus()));
            },
            /** Capture-phase guard on the file input: an oversized file is refused here, before Livewire uploads it. */
            imageChosen(event) {
                const input = this.imageInput();
                const file = event?.target?.files?.[0];
                const max = Number(this.$root?.dataset?.imageMaxBytes ?? 0);
                if (!file || !max || event.target !== input || file.size <= max) return;
                event.stopPropagation();
                this.openImageDialog(file);
                this.imageUploading = false;
                this.imageRejected = true;
                this.imageTooLarge = true;
                input.value = '';
            },
            /** A file was chosen: open the dialog at once with a local preview while Livewire uploads it. */
            imageUploadStarted() {
                this.openImageDialog(this.imageInput()?.files?.[0]);
                this.imageUploading = true;
            },
            imageUploadProgress(event) {
                this.imageProgress = Number(event?.detail?.progress ?? 0);
            },
            /** Livewire now holds the file; the merchant can insert it once the description is filled in. */
            imageUploaded() {
                const input = this.imageInput();
                if (input) input.value = '';
                this.imageUploading = false;
                this.imageProgress = 100;
            },
            imageUploadFailed() {
                this.imageUploading = false;
                this.imageFailed = true;
            },
            /** The server refused the file (type, size or SVG): the dialog shows why and Insert stays off. */
            rejectImage() {
                this.imageRejected = true;
            },
            altInput() {
                this.imageAltInvalid = false;
            },
            /** Requires a description, then lets the server validate, stage and dispatch the image. */
            confirmImage() {
                if (this.imageUploading || this.imageFailed || this.imageRejected) return;
                const alt = String(this.imageAlt ?? '').trim();
                if (alt === '') {
                    this.imageAltInvalid = true;
                    this.$refs.imageAlt?.focus();
                    return;
                }
                this.$wire.set('imageAlt', alt, false);
                this.$wire.uploadImage();
            },
            /** Cancel, Escape: stop a running upload or discard the staged file, then hand focus back to the editor. */
            cancelImage() {
                if (this.imageUploading) this.$wire.cancelUpload('image');
                else this.$wire.discardImage();
                this.closeImageDialog();
            },
            releaseImagePreview() {
                if (this.imagePreview && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') URL.revokeObjectURL(this.imagePreview);
                this.imagePreview = '';
            },
            closeImageDialog() {
                this.releaseImagePreview();
                this.imageDialog = false;
                this.imageUploading = false;
                this.imageFailed = false;
                this.imageRejected = false;
                this.imageTooLarge = false;
                this.imageProgress = 0;
                this.imageAlt = '';
                this.imageAltInvalid = false;
                this.focusEditor();
            },
            focusEditor() {
                if (this.mode === 'html') codeView?.focus();
                else raw(this.editor)?.commands?.focus?.();
            },
            /** Keeps Tab and Shift+Tab inside the open dialog. */
            trapImageFocus(event) {
                if (event.key !== 'Tab') return;
                const focusable = Array.from(this.$refs.imageDialog?.querySelectorAll('button:not([disabled]), input:not([disabled]), [href], select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])') ?? []);
                if (focusable.length === 0) return;
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                const active = document.activeElement;
                if (event.shiftKey && active === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && active === last) {
                    event.preventDefault();
                    first.focus();
                }
            },
            insertImage(url, alt) {
                const isStored = /^\/storage\/pages\/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp|gif)$/.test(url);
                let isPreview = false;
                if (!isStored && typeof window !== 'undefined') {
                    try {
                        const preview = new URL(url, window.location.origin);
                        isPreview = preview.origin === window.location.origin
                            && /^\/livewire(?:-[a-f0-9]+)?\/preview-file\/[^/?#]+$/.test(preview.pathname)
                            && preview.searchParams.has('expires') && preview.searchParams.has('signature');
                    } catch { /* Ignore malformed image sources. */ }
                }
                if ((!isStored && !isPreview) || !alt) return;
                if (this.mode === 'html') {
                    const image = `<img src="${escapeHtml(url)}" alt="${escapeHtml(alt)}">`;
                    const caret = this.sourceCaret === null ? this.content.length : Math.min(this.sourceCaret, this.content.length);
                    this.content = this.content.slice(0, caret) + image + this.content.slice(caret);
                    this.sourceCaret = caret + image.length;
                    this.$wire.set('body', this.content, false);
                    this.closeImageDialog();
                    return;
                }
                raw(this.editor).chain().focus().setImage({ src: url, alt }).run();
                this.closeImageDialog();
            },
        };
    });
}
