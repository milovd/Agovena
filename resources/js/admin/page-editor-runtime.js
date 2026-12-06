import { Editor, Extension } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import StarterKit from '@tiptap/starter-kit';

export { Editor };

const ALIGNABLE_NODES = ['paragraph', 'heading'];

/** Reads the stored alignment class (or a pasted inline text-align); left is the default and stores nothing. */
export function alignmentFromElement(element) {
    const match = /(?:^|\s)ag-align-(left|center|right)(?:\s|$)/.exec(element?.getAttribute?.('class') ?? '');
    if (match) return match[1] === 'left' ? null : match[1];
    const inline = element?.style?.textAlign;
    return inline === 'center' || inline === 'right' ? inline : null;
}

/** Text alignment stored as an ag-align-* class, the only class the page body sanitizer keeps. */
export const PageTextAlign = Extension.create({
    name: 'pageTextAlign',
    addGlobalAttributes() {
        return [{
            types: ALIGNABLE_NODES,
            attributes: {
                textAlign: {
                    default: null,
                    parseHTML: (element) => alignmentFromElement(element),
                    renderHTML: (attributes) => (attributes.textAlign ? { class: `ag-align-${attributes.textAlign}` } : {}),
                },
            },
        }];
    },
    addCommands() {
        return {
            setPageTextAlign: (alignment) => ({ commands }) => {
                const value = alignment === 'center' || alignment === 'right' ? alignment : null;
                return ALIGNABLE_NODES.map((type) => commands.updateAttributes(type, { textAlign: value })).some(Boolean);
            },
        };
    },
});

export function pageEditorExtensions() {
    return [StarterKit.configure({
        heading: { levels: [2, 3, 4] },
        codeBlock: false,
        horizontalRule: false,
        strike: false,
        link: { openOnClick: false, autolink: false, defaultProtocol: 'https', HTMLAttributes: { target: null } },
    }), Image.configure({ allowBase64: false }), PageTextAlign];
}
