// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Places overlapping timed events side by side in a day column.

/**
 * items: [{ top, bottom, ...}] in minutes. Sets item.col and item.cols
 * (and item.span, how many columns it may stretch over to the right).
 */
export function layoutColumns(items) {
  items.sort((a, b) => a.top - b.top || b.bottom - a.bottom);
  let cluster = [];
  let clusterEnd = -1;
  const flush = () => {
    const cols = [];
    for (const it of cluster) {
      let c = cols.findIndex((end) => end <= it.top);
      if (c === -1) { c = cols.length; cols.push(it.bottom); } else cols[c] = it.bottom;
      it.col = c;
    }
    for (const it of cluster) {
      it.cols = cols.length;
      // Stretch right while no other event in the cluster occupies those columns at the same time.
      let span = 1;
      for (let c = it.col + 1; c < cols.length; c++) {
        if (cluster.some((o) => o !== it && o.col === c && o.top < it.bottom && o.bottom > it.top)) break;
        span++;
      }
      it.span = span;
    }
    cluster = [];
  };
  for (const it of items) {
    // Very short events still take up 20 minutes of room, so they stay readable.
    it.bottom = Math.max(it.bottom, it.top + 20);
    if (cluster.length && it.top >= clusterEnd) { flush(); clusterEnd = -1; }
    cluster.push(it);
    clusterEnd = Math.max(clusterEnd, it.bottom);
  }
  if (cluster.length) flush();
  return items;
}

/**
 * Lanes for bars that span several days (all day row, month weeks).
 * bars: [{ startCol, endCol }] (inclusive). Sets bar.lane, returns lane count.
 */
export function layoutLanes(bars) {
  bars.sort((a, b) => a.startCol - b.startCol || (b.endCol - b.startCol) - (a.endCol - a.startCol));
  const lanes = [];
  for (const b of bars) {
    let l = lanes.findIndex((end) => end < b.startCol);
    if (l === -1) { l = lanes.length; lanes.push(b.endCol); } else lanes[l] = b.endCol;
    b.lane = l;
  }
  return lanes.length;
}
