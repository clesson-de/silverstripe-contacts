import assert from 'node:assert/strict';
import test from 'node:test';
import { cropGeometry } from '../avatar-crop.mjs';

test('centers a square crop in portrait, landscape and square images', () => {
    assert.deepEqual(cropGeometry(400, 200, 1).crop, { x: 0.25, y: 0, size: 1 });
    assert.deepEqual(cropGeometry(200, 400, 1).crop, { x: 0, y: 0.25, size: 1 });
    assert.deepEqual(cropGeometry(200, 200, 1).crop, { x: 0, y: 0, size: 1 });
});

test('zoom preserves the center and uses source rather than display pixels', () => {
    const result = cropGeometry(400, 200, 2);
    assert.equal(result.side, 100);
    assert.deepEqual(result.crop, { x: 0.375, y: 0.25, size: 0.5 });
});

test('panning clamps every edge without exposing background', () => {
    for (const [width, height] of [[400, 200], [200, 400], [301, 151]]) {
        for (const zoom of [1, 1.25, 2, 4]) {
            for (const center of [-5, 0, 0.5, 1, 5]) {
                const result = cropGeometry(width, height, zoom, center, center);
                assert.ok(result.left >= 0 && result.top >= 0);
                assert.ok(result.left + result.side <= width);
                assert.ok(result.top + result.side <= height);
            }
        }
    }
});

test('rejects invalid dimensions and zoom', () => {
    for (const args of [[0, 10, 1], [10, -1, 1], [10, 10, 0.5], [10, 10, 5], [NaN, 10, 1]]) {
        assert.throws(() => cropGeometry(...args), RangeError);
    }
});
