/** Bỏ dấu tiếng Việt để gõ "xin chao" vẫn trúng "Xin chào". */
export function normalizeSearch(value: string): string {
  return value
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/đ/g, "d")
    .replace(/Đ/g, "D")
    .toLowerCase()
    .trim();
}

/** Substring trước; không khớp thì sequential-char (gõ "xch" vẫn ra "xin chào"). */
export function fuzzyMatch(query: string, target: string): boolean {
  if (!query) return true;
  if (!target) return false;

  const q = normalizeSearch(query);
  const t = normalizeSearch(target);
  if (!q) return true;
  if (t.includes(q)) return true;

  let qi = 0;
  for (let ti = 0; ti < t.length && qi < q.length; ti++) {
    if (t[ti] === q[qi]) qi++;
  }
  return qi === q.length;
}
