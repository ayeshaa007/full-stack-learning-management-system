import test from 'node:test';
import assert from 'node:assert/strict';
import { getRouteScrollPlan } from '../src/utils/scroll.js';

const location = (pathname, hash = '') => ({ pathname, hash, key: `${pathname}${hash}` });

test('new route navigations scroll to the top', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: location('/'),
      current: location('/student'),
      navigationType: 'PUSH',
    }),
    { type: 'top' },
  );
});

test('same-pathname updates preserve the current scroll position', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: { ...location('/courses'), search: '' },
      current: { ...location('/courses'), search: '?category=1', hash: '#list' },
      navigationType: 'PUSH',
    }),
    { type: 'none' },
  );
});

test('new routes with a hash target scroll to the anchor', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: location('/'),
      current: location('/about', '#team'),
      navigationType: 'PUSH',
    }),
    { type: 'anchor', hash: '#team' },
  );
});

test('back and forward restore a saved history position', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: location('/courses'),
      current: location('/student'),
      navigationType: 'POP',
      savedPosition: 480,
    }),
    { type: 'restore', top: 480 },
  );
});

test('back and forward without a saved position fall back to the top', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: location('/student'),
      current: location('/admin'),
      navigationType: 'POP',
      savedPosition: undefined,
    }),
    { type: 'top' },
  );
});

test('same-pathname back and forward preserves in-page scrolling', () => {
  assert.deepEqual(
    getRouteScrollPlan({
      previous: location('/courses'),
      current: location('/courses'),
      navigationType: 'POP',
      savedPosition: 200,
    }),
    { type: 'none' },
  );
});
