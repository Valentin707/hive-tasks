import assert from 'node:assert/strict';
import test from 'node:test';
import { isRichHtml } from '../../resources/js/rich-text-editor-utils.js';

test('recognizes supported rich text markup', () => {
    assert.equal(isRichHtml('<p>Paragraph</p>'), true);
    assert.equal(isRichHtml('<ol><li>Item</li></ol>'), true);
    assert.equal(isRichHtml('<a href="https://example.test">Link</a>'), true);
});

test('does not classify plain text or unsupported elements as rich text', () => {
    assert.equal(isRichHtml('Plain text'), false);
    assert.equal(isRichHtml('<div>Wrapper</div>'), false);
    assert.equal(isRichHtml('<script>alert(1)</script>'), false);
});
