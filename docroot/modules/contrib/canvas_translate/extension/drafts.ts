import type { DashboardResponse, Kind } from './types.ts';

/** The entity type content items default to when `type` is absent. */
export const PAGE_TYPE = 'canvas_page';

/** One pending draft, flattened from the dashboard's per-language cells. */
export interface DraftRow {
  kind: Kind;
  /**
   * Config sub-type (@see ConfigType) when kind === 'config'; for content, the
   * entity type, absent for canvas_page.
   */
  type?: string;
  /** Numeric for content pages; string config id for config entities. */
  id: number | string;
  label: string;
  langcode: string;
  langName: string;
  percent: number;
  /** Whether a reviewer has approved this draft. */
  approved: boolean;
  /** Whether the user can review, publish or discard it (@see DashboardItem). */
  editable: boolean;
}

/** Stable identity for a draft across the queue and the review screen. */
export function draftRowKey(r: Pick<DraftRow, 'kind' | 'type' | 'id' | 'langcode'>): string {
  const type = r.kind === 'content' && r.type && r.type !== PAGE_TYPE ? `${r.type}:` : '';
  return `${r.kind}:${type}${r.id}:${r.langcode}`;
}

/**
 * Route prefix for a content item: `/page/:id` for canvas_page (the deep-link
 * shape the Translate tab and row operations use), else
 * `/content/:entityType/:id`.
 */
export function contentPath(type: string | undefined, id: number | string): string {
  return !type || type === PAGE_TYPE ? `/page/${id}` : `/content/${type}/${id}`;
}

/** Route to the read-only review screen for a draft. */
export function reviewPath(r: Pick<DraftRow, 'kind' | 'type' | 'id' | 'langcode'>): string {
  return r.kind === 'config'
    ? `/review/config/${r.type}/${encodeURIComponent(String(r.id))}/${r.langcode}`
    : `/review${contentPath(r.type, r.id)}/${r.langcode}`;
}

/** Route to the full editor for a draft. */
export function editorPath(r: Pick<DraftRow, 'kind' | 'type' | 'id' | 'langcode'>): string {
  return r.kind === 'config'
    ? `/config/${r.type}/${encodeURIComponent(String(r.id))}/${r.langcode}`
    : `${contentPath(r.type, r.id)}/${r.langcode}`;
}

/**
 * Flattens a dashboard response to the ordered list of pending drafts (one row
 * per item × language whose status is 'draft'). Shared by the review queue and
 * the review screen's prev/next so both walk the items in the same order.
 */
export function flattenDrafts(data: DashboardResponse | null): DraftRow[] {
  if (!data) return [];
  const langName = (lc: string) => data.languages.find((l) => l.id === lc)?.name ?? lc;
  const out: DraftRow[] = [];
  data.items.forEach((item) => {
    Object.entries(item.translations).forEach(([lc, state]) => {
      if (state.status !== 'draft') return;
      out.push({
        kind: item.kind,
        type: item.kind === 'config' || item.type !== PAGE_TYPE ? item.type : undefined,
        id: item.kind === 'config' ? String(item.id) : Number(item.id),
        label: item.label,
        langcode: lc,
        langName: langName(lc),
        percent: state.percent,
        approved: state.approved ?? false,
        editable: item.editable,
      });
    });
  });
  return out;
}
