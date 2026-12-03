/**
 * Picking categories with subcategories, as the event filter and the mute
 * dialog do it. A main category alone stands for everything under it.
 * Choosing subcategories narrows it: they replace the main category.
 * Un-choosing the last of them falls back to the whole main category, so
 * the category stays picked until it is released itself.
 *
 * Keys are whatever identifies a tag in the caller: slugs or ids.
 */
export interface CategoryKeys<K> {
    key: K;
    children: K[];
}

/** The subcategories of the category that are picked. */
export function pickedChildren<K>(picked: K[], category: CategoryKeys<K>): K[] {
    return category.children.filter((child) => picked.includes(child));
}

/** Whether the category is picked, whole or narrowed. */
export function isCategoryPicked<K>(
    picked: K[],
    category: CategoryKeys<K>,
): boolean {
    return (
        picked.includes(category.key) ||
        pickedChildren(picked, category).length > 0
    );
}

function withoutCategory<K>(picked: K[], category: CategoryKeys<K>): K[] {
    return picked.filter(
        (key) => key !== category.key && !category.children.includes(key),
    );
}

/** Picks the whole category, or releases it and its subcategories. */
export function toggleCategory<K>(
    picked: K[],
    category: CategoryKeys<K>,
    on: boolean,
): K[] {
    const rest = withoutCategory(picked, category);

    return on ? [...rest, category.key] : rest;
}

/** Narrows the category to a subcategory more or less. */
export function toggleSubcategory<K>(
    picked: K[],
    category: CategoryKeys<K>,
    child: K,
    on: boolean,
): K[] {
    const children = pickedChildren(picked, category).filter(
        (key) => key !== child,
    );

    if (on) {
        children.push(child);
    }

    const rest = withoutCategory(picked, category);

    return children.length ? [...rest, ...children] : [...rest, category.key];
}
