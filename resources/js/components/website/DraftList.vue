<script setup lang="ts">
// The list every website page shares: one filter row, one table, one button per row, the add button in the header.
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
type DraftItem = {
    publicId: string;
    title: string | null;
    archived: boolean;
    parentIds?: string[];
    languages?: Record<'en' | 'bm', { complete: boolean }>;
};
type Filters = {
    search: string;
    branch_id?: string | number;
    category_id?: string;
    archived: boolean;
};
const props = defineProps<{
    data: {
        type?: string;
        canManage: boolean;
        branches?: Array<{ id: number; name: string }>;
        categories?: Array<{
            publicId: string;
            title: string | null;
            parentIds: string[];
        }>;
        items: DraftItem[];
        page: number;
        pages: number;
    };
    base: string;
    title: string;
    singular: string;
    verb: string;
    filters: Filters & { data: () => object };
    column?: string;
    columnText?: (item: any) => string | null | undefined;
}>();
// The page's own filter form: typing here filters its list.
const query = props.filters;
const languages = ['en', 'bm'] as const;
const field =
    'min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const go = (page: number) => ({ ...props.filters.data(), page });
</script>
<template>
    <Teleport v-if="data.canManage" defer to="#settings-actions"
        ><Button as-child class="rounded-full"
            ><Link :href="`${base}/create`"
                >{{ verb }} {{ singular }}</Link
            ></Button
        ></Teleport
    >
    <div class="flex min-w-0 flex-wrap items-center gap-2" role="search">
        <label class="w-full min-w-0 sm:w-72"
            ><span class="sr-only">Search {{ title }}</span
            ><input
                v-model="query.search"
                type="search"
                maxlength="150"
                :placeholder="`Search ${title === 'FAQs' ? title : title.toLowerCase()}`"
                :class="field"
        /></label>
        <label
            v-if="data.type !== 'faq' && data.type !== 'service_category'"
            class="w-full min-w-0 sm:w-52"
            ><span class="sr-only">Branch</span
            ><select v-model="query.branch_id" :class="field">
                <option value="">All branches</option>
                <option v-for="b in data.branches" :key="b.id" :value="b.id">
                    {{ b.name }}
                </option>
            </select></label
        >
        <label v-if="data.categories" class="w-full min-w-0 sm:w-52"
            ><span class="sr-only">Category</span
            ><select v-model="query.category_id" :class="field">
                <option value="">All categories</option>
                <option
                    v-for="c in data.categories"
                    :key="c.publicId"
                    :value="c.publicId"
                >
                    {{ c.parentIds.length ? '↳ ' : '' }}{{ c.title }}
                </option>
            </select></label
        >
        <div
            class="flex min-h-11 items-center gap-2 text-[13px] font-medium sm:ml-auto lg:min-h-9"
        >
            Show archived<Switch
                :model-value="query.archived"
                label="Show archived"
                @update:model-value="query.archived = $event"
            />
        </div>
    </div>
    <section
        class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
        :aria-label="`${title} list`"
    >
        <p
            v-if="!data.items.length"
            class="py-8 text-center text-sm text-muted-foreground"
        >
            No {{ title === 'FAQs' ? title : title.toLowerCase() }} found
        </p>
        <table v-else class="w-full table-fixed text-left text-[13.5px]">
            <thead>
                <tr
                    class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                >
                    <th>{{ data.type === 'faq' ? 'Question' : 'Title' }}</th>
                    <th v-if="column" class="hidden w-[20%] md:table-cell">
                        {{ column }}
                    </th>
                    <th class="hidden w-32 sm:table-cell">English</th>
                    <th class="hidden w-36 sm:table-cell">Bahasa Melayu</th>
                    <th class="hidden w-28 lg:table-cell">Status</th>
                    <th class="w-20"><span class="sr-only">Action</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="x in data.items"
                    :key="x.publicId"
                    class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                >
                    <td class="font-semibold">
                        <span
                            v-if="
                                x.parentIds?.length &&
                                data.type === 'service_category'
                            "
                            class="text-muted-foreground"
                            aria-hidden="true"
                            >↳ </span
                        >{{ x.title || 'Incomplete draft'
                        }}<span class="mt-1 flex flex-wrap gap-1.5 sm:hidden"
                            ><StatusBadge
                                v-for="l in languages"
                                :key="l"
                                :status="l"
                                :label="`${l.toUpperCase()} ${x.languages?.[l].complete ? 'ready' : 'incomplete'}`"
                                :tone="
                                    x.languages?.[l].complete
                                        ? 'success'
                                        : 'warning'
                                "
                        /></span>
                    </td>
                    <td v-if="column" class="hidden md:table-cell">
                        {{ columnText?.(x) || '—' }}
                    </td>
                    <td
                        v-for="l in languages"
                        :key="l"
                        class="hidden sm:table-cell"
                    >
                        <StatusBadge
                            :status="l"
                            :label="
                                x.languages?.[l].complete
                                    ? 'Ready'
                                    : 'Incomplete'
                            "
                            :tone="
                                x.languages?.[l].complete
                                    ? 'success'
                                    : 'warning'
                            "
                        />
                    </td>
                    <td class="hidden lg:table-cell">
                        <StatusBadge
                            status="state"
                            :label="x.archived ? 'Archived' : 'Draft'"
                            tone="neutral"
                        />
                    </td>
                    <td class="text-right">
                        <Button
                            as-child
                            variant="outline"
                            size="sm"
                            class="rounded-full"
                            ><Link
                                :href="`${base}/${x.publicId}`"
                                :aria-label="`${data.canManage ? 'Edit' : 'View'} ${x.title}`"
                                >{{ data.canManage ? 'Edit' : 'View' }}</Link
                            ></Button
                        >
                    </td>
                </tr>
            </tbody>
        </table>
        <nav
            v-if="data.pages > 1"
            class="flex items-center gap-3 px-2 pt-3 text-sm"
        >
            <Link
                v-if="data.page > 1"
                :href="base"
                :data="go(data.page - 1)"
                class="text-link"
                >Previous</Link
            ><span class="text-muted-foreground"
                >{{ data.page }} / {{ data.pages }}</span
            ><Link
                v-if="data.page < data.pages"
                :href="base"
                :data="go(data.page + 1)"
                class="text-link"
                >Next</Link
            >
        </nav>
    </section>
</template>
