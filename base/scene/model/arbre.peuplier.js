// Le peuplier de arbre.js : un fuseau haut et étroit sur un tronc qui dépasse à peine.
import { build as buildTree } from './arbre.js';

// Les peupliers du bourg du prototype, au même titre que les GRAINES de arbre.js
export const GRAINES = [3, 5, 16, 17, 20, 22, 31, 34, 35, 37, 40, 161, 163];

export function build(THREE, helpers, { graine = 1 } = {}) {
	return buildTree(THREE, helpers, { essence: 'peuplier', graine });
}
