<script setup lang="ts">
/**
 * Page review (owner, 4 Dec 2026): one smooth open and close for every collapsible part (helpful-info cards, table row
 * details). Wrap the element that has the v-if. The height, padding and fade animate both ways; a table row animates
 * its cells' contents, because a <tr> itself cannot change height. Reduced-motion users get no animation.
 */
// Owner, 9 Dec 2026 (page review 53): "too fast, slow it a little to feel smooth", for every page.
const OPEN_MS = 360;
const CLOSE_MS = 280;
const EASING = 'cubic-bezier(0.2, 0, 0, 1)';

function collapsedFrame(): Keyframe {
    return {
        height: '0px',
        paddingTop: '0px',
        paddingBottom: '0px',
        marginTop: '0px',
        marginBottom: '0px',
        opacity: 0,
    };
}

function slide(node: HTMLElement, opening: boolean): Animation {
    const style = getComputedStyle(node);
    const full: Keyframe = {
        height: `${node.scrollHeight}px`,
        paddingTop: style.paddingTop,
        paddingBottom: style.paddingBottom,
        marginTop: style.marginTop,
        marginBottom: style.marginBottom,
        opacity: 1,
    };
    const overflow = node.style.overflow;
    node.style.overflow = 'hidden';
    const animation = node.animate(
        opening ? [collapsedFrame(), full] : [full, collapsedFrame()],
        { duration: opening ? OPEN_MS : CLOSE_MS, easing: EASING },
    );
    const restore = () => (node.style.overflow = overflow);
    animation.addEventListener('finish', restore);
    animation.addEventListener('cancel', restore);

    return animation;
}

function run(el: Element, done: () => void, opening: boolean): void {
    const node = el as HTMLElement;

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        done();

        return;
    }

    const targets =
        node.tagName === 'TR'
            ? [...node.children].flatMap((cell) => [
                  cell as HTMLElement,
                  ...([...cell.children] as HTMLElement[]),
              ])
            : [node];
    const animations = targets.map((target) =>
        target.tagName === 'TD' || target.tagName === 'TH'
            ? target.animate(
                  opening
                      ? [
                            { paddingTop: '0px', paddingBottom: '0px' },
                            {
                                paddingTop: getComputedStyle(target).paddingTop,
                                paddingBottom:
                                    getComputedStyle(target).paddingBottom,
                            },
                        ]
                      : [
                            {
                                paddingTop: getComputedStyle(target).paddingTop,
                                paddingBottom:
                                    getComputedStyle(target).paddingBottom,
                            },
                            { paddingTop: '0px', paddingBottom: '0px' },
                        ],
                  {
                      duration: opening ? OPEN_MS : CLOSE_MS,
                      easing: EASING,
                  },
              )
            : slide(target, opening),
    );
    Promise.allSettled(animations.map((animation) => animation.finished)).then(
        () => done(),
    );
}
</script>

<template>
    <Transition
        :css="false"
        @enter="(el, done) => run(el, done, true)"
        @leave="(el, done) => run(el, done, false)"
    >
        <slot />
    </Transition>
</template>
