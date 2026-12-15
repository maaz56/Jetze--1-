/**
 * TBO returns a "Name" array with one entry per room. Every room name must be shown
 * from search to booking, in order, even when the names are identical.
 */
export const formatRoomNames = (name, fallback = "Standard Room") => {
  const names = (Array.isArray(name) ? name : [name])
    .map((entry) => String(entry ?? "").trim())
    .filter(Boolean);

  if (names.length === 0) return fallback;
  if (names.length === 1) return names[0];

  return names.map((entry, index) => `Room ${index + 1}: ${entry}`).join(" + ");
};
