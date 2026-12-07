/*
 * HTML mode of the page editor: CodeMirror 6 with only the pieces a source editor needs (line numbers,
 * fold gutter, active line, history, HTML highlighting). Loaded on demand the first time a merchant opens
 * HTML mode, so other Admin screens never download it. @lezer/html is used directly instead of
 * @codemirror/lang-html to keep the embedded CSS and JavaScript parsers out of the bundle.
 */
import { history, historyKeymap, defaultKeymap, indentLess, indentMore } from '@codemirror/commands';
import {
    HighlightStyle, LRLanguage, codeFolding, foldGutter, foldKeymap, foldNodeProp, indentNodeProp, indentUnit, syntaxHighlighting,
} from '@codemirror/language';
import { EditorSelection, EditorState } from '@codemirror/state';
import {
    EditorView, drawSelection, highlightActiveLine, highlightActiveLineGutter, highlightSpecialChars, keymap, lineNumbers,
} from '@codemirror/view';
import { parser } from '@lezer/html';
import { tags } from '@lezer/highlight';

export const CODE_INDENT = '  ';

/** Element folds from the end of its opening tag to the start of its closing tag; comments fold inside their markers. */
export const htmlSourceLanguage = LRLanguage.define({
    name: 'html',
    parser: parser.configure({
        props: [
            foldNodeProp.add({
                Element(node) {
                    const open = node.firstChild;
                    const close = node.lastChild;
                    if (!open || open.name !== 'OpenTag') return null;
                    return { from: open.to, to: close && close.name === 'CloseTag' ? close.from : node.to };
                },
                Comment(node, state) {
                    const end = state.doc.sliceString(node.to - 3, node.to) === '-->' ? node.to - 3 : node.to;
                    return { from: node.from + 4, to: end };
                },
            }),
            indentNodeProp.add({
                Element(context) {
                    const closing = /^\s*<\//.test(context.textAfter);
                    return context.lineIndent(context.node.from) + (closing ? 0 : context.unit);
                },
            }),
        ],
    }),
    languageData: { commentTokens: { block: { open: '<!--', close: '-->' } } },
});

/** Token classes reuse the ag-code__* colours, so light and dark themes come from the --ag-code-* tokens. */
export const htmlHighlightStyle = HighlightStyle.define([
    { tag: tags.angleBracket, class: 'ag-code__punct' },
    { tag: tags.definitionOperator, class: 'ag-code__punct' },
    { tag: tags.tagName, class: 'ag-code__tag' },
    { tag: tags.attributeName, class: 'ag-code__attr' },
    { tag: tags.attributeValue, class: 'ag-code__value' },
    { tag: tags.character, class: 'ag-code__entity' },
    { tag: tags.blockComment, class: 'ag-code__comment' },
    { tag: [tags.documentMeta, tags.processingInstruction], class: 'ag-code__meta' },
    { tag: tags.invalid, class: 'ag-code__invalid' },
]);

/** CodeMirror theme on the --ag-code-* tokens from _page-editor.css, so light and dark follow the Admin theme. */
const codeTheme = EditorView.theme({
    '&': { height: '100%', backgroundColor: 'transparent', color: 'var(--ag-code-text)' },
    '&.cm-focused': { outline: 'none', boxShadow: 'inset 0 0 0 2px var(--ag-color-primary-soft)' },
    '.cm-scroller': {
        fontFamily: 'ui-monospace, "Cascadia Code", "JetBrains Mono", SFMono-Regular, Consolas, monospace',
        fontSize: '0.8125rem',
        lineHeight: '1.6',
    },
    '.cm-content': { padding: '0.75rem 0', caretColor: 'var(--ag-code-text)' },
    '.cm-line': { padding: '0 1.5rem 0 0.75rem' },
    '.cm-cursor, .cm-dropCursor': { borderLeftColor: 'var(--ag-code-text)' },
    '.cm-activeLine': { backgroundColor: 'var(--ag-code-active-line)' },
    '&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection': {
        backgroundColor: 'var(--ag-code-selection)',
    },
    '.cm-gutters': {
        backgroundColor: 'var(--ag-code-gutter-bg)',
        color: 'var(--ag-code-gutter)',
        borderRight: '1px solid var(--ag-color-border)',
    },
    '.cm-lineNumbers .cm-gutterElement': { minWidth: '2.25rem', padding: '0 0.25rem 0 0.75rem' },
    '.cm-activeLineGutter': { backgroundColor: 'var(--ag-code-active-line)', color: 'var(--ag-code-gutter-active)' },
    '.cm-foldGutter .cm-gutterElement': {
        display: 'flex', alignItems: 'center', justifyContent: 'center', width: '1.1rem', paddingRight: '0.25rem', cursor: 'pointer',
    },
    '.cm-foldPlaceholder': {
        margin: '0 0.15rem',
        padding: '0 0.4rem',
        border: '1px solid var(--ag-color-border)',
        borderRadius: '4px',
        backgroundColor: 'var(--ag-code-fold-bg)',
        color: 'var(--ag-code-punct)',
        cursor: 'pointer',
    },
    '.cm-specialChar': { color: 'var(--ag-code-invalid)' },
});

/** Tab indents like VS Code: two spaces at the caret, or the selected lines when text is selected. */
export function indentOrInsert(view) {
    if (view.state.readOnly) return false;
    if (view.state.selection.ranges.some((range) => !range.empty)) return indentMore(view);
    view.dispatch(view.state.update(view.state.replaceSelection(CODE_INDENT), { scrollIntoView: true, userEvent: 'input' }));
    return true;
}

function foldMarker(open) {
    const marker = document.createElement('span');
    marker.className = 'ag-code-fold';
    marker.dataset.open = open ? 'true' : 'false';
    return marker;
}

/** Editor extensions without DOM side effects, shared by the view and the unit tests. */
export function codeEditorExtensions({ phrases = {}, label = 'HTML', onChange = null, onSelection = null } = {}) {
    return [
        lineNumbers(),
        foldGutter({ markerDOM: foldMarker }),
        codeFolding(),
        highlightActiveLineGutter(),
        highlightActiveLine(),
        highlightSpecialChars(),
        drawSelection(),
        history(),
        codeTheme,
        htmlSourceLanguage,
        syntaxHighlighting(htmlHighlightStyle),
        indentUnit.of(CODE_INDENT),
        EditorState.tabSize.of(2),
        EditorState.phrases.of(phrases),
        keymap.of([
            { key: 'Tab', run: indentOrInsert, shift: indentLess },
            ...foldKeymap,
            ...historyKeymap,
            ...defaultKeymap,
        ]),
        EditorView.contentAttributes.of({ 'aria-label': label, spellcheck: 'false', autocapitalize: 'off', autocorrect: 'off' }),
        EditorView.updateListener.of((update) => {
            if (update.docChanged) onChange?.(update.state.doc.toString());
            if (update.docChanged || update.selectionSet) {
                const { from, to } = update.state.selection.main;
                onSelection?.(from, to);
            }
        }),
    ];
}

/** The smallest replacement turning `before` into `after`, so folds and history survive toolbar edits. */
export function minimalChange(before, after) {
    let start = 0;
    const limit = Math.min(before.length, after.length);
    while (start < limit && before[start] === after[start]) start++;
    let end = 0;
    while (end < limit - start && before[before.length - 1 - end] === after[after.length - 1 - end]) end++;
    return { from: start, to: before.length - end, insert: after.slice(start, after.length - end) };
}

export function createCodeEditor(parent, doc, options = {}) {
    return new EditorView({
        parent,
        state: EditorState.create({ doc, extensions: codeEditorExtensions(options) }),
    });
}

/** Replaces the document when the source changed outside the editor (toolbar, image upload) and optionally selects a range. */
export function syncCodeEditor(view, text, selection = null) {
    const current = view.state.doc.toString();
    const spec = {};
    if (current !== text) spec.changes = minimalChange(current, text);
    if (selection) spec.selection = EditorSelection.range(selection.start, selection.end);
    if (!spec.changes && !spec.selection) return;
    view.dispatch({ ...spec, scrollIntoView: Boolean(selection) });
}
