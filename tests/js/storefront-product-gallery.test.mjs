import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerProductComponents } from '../../resources/js/storefront/product.js';

function gallery(dataset) {
    const factories = {};
    registerProductComponents({ data: (name, value) => { factories[name] = value; } });
    const component = factories.storefrontProductGallery();
    component.$root = { dataset };
    component.$refs = {};
    component.$nextTick = () => {};
    component.init();

    return component;
}

test('the product gallery switches srcset together with src', () => {
    const component = gallery({
        images: JSON.stringify(['/storage/a.jpg', '/storage/b.jpg']),
        srcsets: JSON.stringify(['/storage/image-variants/a.jpg.320w.webp 320w', '']),
    });

    assert.equal(component.currentImage(), '/storage/a.jpg');
    assert.equal(component.currentSrcset(), '/storage/image-variants/a.jpg.320w.webp 320w');

    component.select(1);

    assert.equal(component.currentImage(), '/storage/b.jpg');
    // An image without variants must drop the previous srcset, or the browser keeps showing it.
    assert.equal(component.currentSrcset(), '');
});

test('a theme without srcset data keeps working with plain urls', () => {
    const component = gallery({ images: JSON.stringify(['/storage/a.jpg']) });

    assert.equal(component.currentImage(), '/storage/a.jpg');
    assert.equal(component.currentSrcset(), '');
});
