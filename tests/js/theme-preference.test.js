import assert from 'node:assert/strict';
import test from 'node:test';
import { isAllowedTheme } from '../../resources/js/theme-preference.js';

test('accepts each supported theme preference', () => {
    assert.equal(isAllowedTheme('light'), true);
    assert.equal(isAllowedTheme('dark'), true);
    assert.equal(isAllowedTheme('hive'), true);
});

test('rejects unknown theme preferences', () => {
    assert.equal(isAllowedTheme('solarized'), false);
    assert.equal(isAllowedTheme('DARK'), false);
    assert.equal(isAllowedTheme(''), false);
});
