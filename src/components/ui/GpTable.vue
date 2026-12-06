<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="gp-table-wrap">
		<table class="gp-table">
			<caption v-if="caption" class="gp-table__caption">{{ caption }}</caption>
			<thead>
				<tr>
					<th
						v-for="column in columns"
						:key="column.key"
						scope="col"
						:class="`gp-table__cell--${column.align ?? 'start'}`">
						{{ column.label }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-if="rows.length === 0">
					<td class="gp-table__empty" :colspan="columns.length">
						<slot name="empty">{{ emptyText }}</slot>
					</td>
				</tr>
				<tr
					v-for="row in rows"
					:key="String(row[rowKey])"
					class="gp-table__row"
					:class="{ 'gp-table__row--clickable': clickable }"
					:tabindex="clickable ? 0 : undefined"
					@click="clickable && emit('row-click', row)"
					@keydown.enter="clickable && emit('row-click', row)"
					@keydown.space.prevent="clickable && emit('row-click', row)">
					<td
						v-for="column in columns"
						:key="column.key"
						:class="`gp-table__cell--${column.align ?? 'start'}`">
						<slot :name="`cell-${column.key}`" :row="row">{{ row[column.key] }}</slot>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script setup lang="ts">
export interface GpTableColumn {
	key: string
	label: string
	align?: 'start' | 'end'
}

withDefaults(defineProps<{
	columns: GpTableColumn[]
	rows: Record<string, unknown>[]
	rowKey?: string
	caption?: string
	emptyText?: string
	clickable?: boolean
}>(), {
	rowKey: 'id',
	caption: undefined,
	emptyText: 'Nothing to show.',
	clickable: false,
})

const emit = defineEmits<{
	(e: 'row-click', row: Record<string, unknown>): void
}>()
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-table-wrap { @include ui.gp-ui-tokens; overflow-x: auto; }

.gp-table {
	width: 100%;
	border-collapse: collapse;
	color: var(--gp-ui-fg);
	font: 400 14px/1.4 var(--gp-ui-font);

	&__caption { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }

	th {
		padding: 10px 16px;
		border-bottom: 1px solid var(--gp-ui-border-strong);
		color: var(--gp-ui-fg-muted);
		font: 500 12px/1.3 var(--gp-ui-font);
		text-align: start;
	}
	td { padding: 12px 16px; border-bottom: 1px solid var(--gp-ui-border); }

	&__cell--end { text-align: end; }
	&__empty { padding: 32px 16px; text-align: center; color: var(--gp-ui-fg-muted); }

	&__row--clickable { cursor: pointer; }
	&__row--clickable:hover { background: var(--gp-ui-sunken); }
	&__row--clickable:focus-visible { @include ui.gp-ui-focus-ring; outline-offset: -2px; }
}
</style>
