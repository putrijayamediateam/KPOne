import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// UI-P1-5 (audit N-01): Register visit and Create patient ask before leaving with unsaved typing.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const load = () => {
    const hooks = { mounted: [], unmount: [] };
    const listeners = {};
    const windowStub = {
        location: { pathname: '/registration/create' },
        confirmAnswer: false,
        asked: 0,
        confirm() {
            windowStub.asked++;

            return windowStub.confirmAnswer;
        },
        addEventListener: (name, fn) => (listeners[name] = fn),
        removeEventListener: (name) => delete listeners[name],
    };
    let before = null;
    const exports = {};
    runInNewContext(
        ts.transpileModule(read('resources/js/composables/useLeaveGuard.ts'), {
            compilerOptions: { module: ts.ModuleKind.CommonJS },
        }).outputText,
        {
            exports,
            window: windowStub,
            JSON,
            require: (name) =>
                name === 'vue'
                    ? {
                          nextTick: async () => {},
                          onMounted: (fn) => hooks.mounted.push(fn),
                          onBeforeUnmount: (fn) => hooks.unmount.push(fn),
                      }
                    : {
                          router: {
                              on: (_name, fn) => {
                                  before = fn;

                                  return () => (before = null);
                              },
                          },
                      },
        },
    );

    return { exports, hooks, listeners, windowStub, fire: (e) => before?.(e) };
};
const visit = (method, pathname) => {
    const event = {
        detail: { visit: { method, url: { pathname } } },
        stopped: false,
        preventDefault() {
            event.stopped = true;
        },
    };

    return event;
};

test('leaving with typing asks first; untouched, saving or same-page visits never ask', async () => {
    const { exports, hooks, listeners, windowStub, fire } = load();
    const data = { name: 'Synthetic' };
    const form = { processing: false, data: () => ({ ...data }) };
    exports.useLeaveGuard(form);
    await hooks.mounted[0]();

    const untouched = visit('get', '/registration');
    fire(untouched);
    assert.equal(untouched.stopped, false);
    assert.equal(windowStub.asked, 0);

    data.name = 'Synthetic Patient';
    const post = visit('post', '/registration');
    fire(post);
    const search = visit('get', '/registration/create');
    fire(search);
    assert.equal(post.stopped || search.stopped, false);
    assert.equal(windowStub.asked, 0);

    const away = visit('get', '/registration');
    fire(away);
    assert.equal(away.stopped, true);
    assert.equal(windowStub.asked, 1);

    windowStub.confirmAnswer = true;
    const leave = visit('get', '/registration');
    fire(leave);
    assert.equal(leave.stopped, false);

    const unload = {
        stopped: false,
        preventDefault: () => (unload.stopped = true),
    };
    listeners.beforeunload(unload);
    assert.equal(unload.stopped, true);

    form.processing = true;
    const saving = visit('get', '/registration');
    fire(saving);
    assert.equal(saving.stopped, false);

    hooks.unmount[0]();
    assert.equal(listeners.beforeunload, undefined);
});

test('Register visit and Create patient use the guard', () => {
    for (const path of [
        'resources/js/pages/Registration/Create.vue',
        'resources/js/pages/Patient/Create.vue',
    ]) {
        assert.match(read(path), /useLeaveGuard\(form\);/, path);
    }
});
