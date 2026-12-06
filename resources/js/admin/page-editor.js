/*
 * Page body editor: Tiptap in Visual mode, a code editor (textarea over a highlight layer) in HTML mode.
 * Both modes edit the same `content` string, which is deferred to Livewire `body`.
 * The pure helpers below (formatHtml, highlightHtml and the *Source toolbar helpers) are unit tested.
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

function tagSegments(token) {
    const segments = [['ag-code__punct', token.closing ? '</' : '<'], ['ag-code__tag', token.rawName]];
    for (const [, space, name, equals, value] of token.attributes.matchAll(ATTRIBUTE_PATTERN)) {
        segments.push([null, space], ['ag-code__attr', name]);
        if (equals !== undefined) segments.push(['ag-code__punct', equals], ['ag-code__value', value]);
    }
    segments.push([null, token.tail.replace('/', '')], ['ag-code__punct', token.tail.includes('/') ? '/>' : '>']);
    return segments;
}

function tokenSegments(token) {
    if (token.type === 'comment') return [['ag-code__comment', token.value]];
    if (token.type === 'tag') return tagSegments(token);
    return [[null, token.value]];
}

/** Highlighted markup per source line; spans never cross a line break so each line is valid on its own. */
export function highlightLines(html) {
    const lines = [''];
    for (const token of tokenizeHtml(html)) {
        for (const [className, text] of tokenSegments(token)) {
            text.split('\n').forEach((part, index) => {
                if (index > 0) lines.push('');
                if (part === '') return;
                const escaped = escapeHtml(part);
                lines[lines.length - 1] += className ? `<span class="${className}">${escaped}</span>` : escaped;
            });
        }
    }
    return lines;
}

/** Builds the escaped highlight markup for the HTML mode layer; raw source never reaches the DOM unescaped. */
export function highlightHtml(html) {
    return highlightLines(html).join('\n');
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

export function registerPageEditorComponents(Alpine) {
    const raw = (value) => (typeof Alpine.raw === 'function' ? Alpine.raw(value) : value);

    Alpine.data('agPageEditor', () => ({
        mode: 'visual',
        content: '',
        editor: null,
        disposed: false,
        active: {},
        block: 'p',
        align: 'left',
        sourceCaret: null,
        async init() {
            this.content = this.$root.dataset.initialBody ?? '';
            this.$wire.set('body', this.content, false);
            this.$watch?.('content', () => this.renderSource());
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
            this.refreshState();
        },
        destroy() {
            this.disposed = true;
            raw(this.editor)?.destroy();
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
                editor.commands.setContent(this.content);
                this.content = editor.getHTML();
                this.$wire.set('body', this.content, false);
                this.mode = 'visual';
                this.refreshState();
            } else {
                this.content = formatHtml(editor.getHTML());
                this.$wire.set('body', this.content, false);
                this.mode = 'html';
                this.active = {};
                this.sourceCaret = null;
                this.renderSource();
            }
        },
        /** One block per source line, numbered through data-line, so wrapped lines keep their number on the first row. */
        highlighted() {
            return highlightLines(this.content).map((line, index) => `<span class="ag-code-editor__line" data-line="${index + 1}">${line}</span>`).join('');
        },
        /** The Alpine CSP build forbids x-html, so the highlight layer is painted here whenever content changes. */
        renderSource() {
            if (this.$refs?.highlight) this.$refs.highlight.innerHTML = this.highlighted();
        },
        syncScroll() {
            const area = this.$refs?.source;
            if (area && this.$refs.highlight) this.$refs.highlight.style.transform = `translate(${-area.scrollLeft}px, ${-area.scrollTop}px)`;
        },
        insertTab(event) {
            if (event?.shiftKey) return;
            event?.preventDefault?.();
            const [start, end] = this.sourceSelection();
            this.applySource({ text: this.content.slice(0, start) + INDENT + this.content.slice(end), start: start + INDENT.length, end: start + INDENT.length });
        },
        updateSource() {
            this.$wire.set('body', this.content, false);
            this.trackSource();
        },
        sourceSelection() {
            const area = this.$refs?.source;
            if (area && typeof area.selectionStart === 'number') return [area.selectionStart, area.selectionEnd];
            const caret = this.sourceCaret ?? this.content.length;
            return [caret, caret];
        },
        trackSource() {
            const [start] = this.sourceSelection();
            this.sourceCaret = start;
            const block = sourceBlockAt(this.content, start);
            this.block = block && BLOCK_FORMATS.includes(block.tag) ? block.tag : 'p';
            this.align = alignmentOfTag(block?.openTag);
        },
        applySource(result) {
            this.content = result.text;
            this.sourceCaret = result.end;
            this.$wire.set('body', this.content, false);
            const area = this.$refs?.source;
            if (!area) return;
            area.value = this.content;
            const restore = () => {
                area.focus();
                area.setSelectionRange(result.start, result.end);
                this.trackSource();
            };
            if (typeof this.$nextTick === 'function') this.$nextTick(restore);
            else restore();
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
        /** Runs once Livewire holds the upload: asks for the description, then lets the server stage and dispatch the image. */
        imageUploaded() {
            const input = this.imageInput();
            if (input) input.value = '';
            const alt = (window.prompt(this.$root.dataset.imageAltPrompt, '') ?? '').trim();
            if (alt === '') return;
            this.$wire.set('imageAlt', alt, false);
            this.$wire.uploadImage();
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
                return;
            }
            raw(this.editor).chain().focus().setImage({ src: url, alt }).run();
        },
    }));
}
