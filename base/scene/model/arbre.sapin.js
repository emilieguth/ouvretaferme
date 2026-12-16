// Le sapin de arbre.js : trois jupes coniques dentelées qui se recouvrent, deux fois plus haut que large.
import { build as buildTree } from './arbre.js';

// Les sapins du bourg du prototype, au même titre que les GRAINES de arbre.js
export const GRAINES = [1, 9, 10, 15, 21, 25, 27, 33, 41, 44, 46, 88, 156, 165];

export function build(THREE, helpers, { graine = 1 } = {}) {
	return buildTree(THREE, helpers, { essence: 'sapin', graine });
}
