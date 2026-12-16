// Le fruitier de fruitier.js, chargé de fruits dorés : poirier, prunier ou abricotier vu de loin.
import { build as buildTree } from './fruitier.js';

export { GRAINES } from './fruitier.js';

export function build(THREE, helpers, { graine = 1 } = {}) {
	return buildTree(THREE, helpers, { fruit: 'or', graine });
}
