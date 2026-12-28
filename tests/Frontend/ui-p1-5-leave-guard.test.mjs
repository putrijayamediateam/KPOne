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
        addEventListener: (name, fn) => (listeners[name] = fn),
        removeEventListener: (name) => delete listeners[name],
    };
    let before = null;
    const visited = [];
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
                          ref: (value) => ({ value }),
                          nextTick: async () => {},
                          onMounted: (fn) => hooks.mounted.push(fn),
                          onBeforeUnmount: (fn) => hooks.unmount.push(fn),
                      }
                    : {
                          router: {
                              // Sending a visit fires `before` again, as Inertia does.
                              visit: (url, options) => {
                                  const again = visit(
                                      options.method,
                                      url.pathname,
                                  );
                                  before?.(again);

                                  if (!again.stopped) {
                                      visited.push(url.pathname);
                                  }
                              },
                              on: (_name, fn) => {
                                  before = fn;

                                  return () => (before = null);
                              },
                          },
                      },
        },
    );

    return { exports, hooks, listeners, visited, fire: (e) => before?.(e) };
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
    const { exports, hooks, listeners, visited, fire } = load();
    const data = { name: 'Synthetic' };
    const form = { processing: false, data: () => ({ ...data }) };
    const { asking, leave } = exports.useLeaveGuard(form);
    await hooks.mounted[0]();

    const untouched = visit('get', '/registration');
    fire(untouched);
    assert.equal(untouched.stopped, false);
    assert.equal(asking.value, false);

    data.name = 'Synthetic Patient';
    const post = visit('post', '/registration');
    fire(post);
    const search = visit('get', '/registration/create');
    fire(search);
    assert.equal(post.stopped || search.stopped, false);
    assert.equal(asking.value, false);

    const away = visit('get', '/registration');
    fire(away);
    assert.equal(away.stopped, true);
    assert.equal(asking.value, true);

    // Stay here: nothing is sent, and the next link asks again.
    asking.value = false;
    assert.deepEqual(visited, []);
    fire(visit('get', '/registration'));
    assert.equal(asking.value, true);

    // Leave page: the held visit is sent once, without asking again.
    leave();
    assert.equal(asking.value, false);
    assert.deepEqual(visited, ['/registration']);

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
        assert.match(
            read(path),
            /const leaveGuard = useLeaveGuard\(form\);/,
            path,
        );
        assert.match(read(path), /<LeavePageDialog v-model:open="leaving" @leave="leaveGuard\.leave"/, path);
    }
});
