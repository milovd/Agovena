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
    assert.equal(component.currentSizes(), '');
    assert.equal(component.currentWidth(), null);
    assert.equal(component.currentHeight(), null);
});

test('the product gallery switches sizes, width and height with the photo', () => {
    const component = gallery({
        images: JSON.stringify(['/storage/wide.jpg', '/storage/square.jpg', '/storage/plain.jpg']),
        srcsets: JSON.stringify(['/storage/image-variants/wide.jpg.320w.webp 320w', '/storage/image-variants/square.jpg.320w.webp 320w', '']),
        sizes: JSON.stringify(['calc(90vw * 1.5)', '90vw', '90vw']),
        dimensions: JSON.stringify([[1536, 1024], [800, 800], null]),
    });

    assert.equal(component.currentSizes(), 'calc(90vw * 1.5)');
    assert.equal(component.currentWidth(), 1536);
    assert.equal(component.currentHeight(), 1024);

    component.select(1);

    // A square photo in the square box needs only the box width, and its own intrinsic size.
    assert.equal(component.currentSizes(), '90vw');
    assert.equal(component.currentWidth(), 800);
    assert.equal(component.currentHeight(), 800);

    component.select(2);

    // Unknown dimensions drop the attributes instead of keeping the previous photo's size.
    assert.equal(component.currentWidth(), null);
    assert.equal(component.currentHeight(), null);
});
