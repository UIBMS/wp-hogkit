const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const source = fs.readFileSync(path.join(__dirname, '../assets/admin/admin.js'), 'utf8');
const links = Object.fromEntries(['overview','products','settings','diagnostics'].map(v=>[v, '/wp-admin/admin.php?page=wp-hogkit&view='+v]));
const config = {version:'0.0.1',view:'overview',appearance:'auto',links,actionUrl:'/wp-admin/admin-post.php',nonce:'fixture',storage:{cache_bytes:2000000,diagnostics_bytes:1000000,history_bytes:50000000}};
function mount(view, patch={}) {
	let tree;
	const node={dataset:{config:JSON.stringify({...config,view,...patch})}};
	const element = {
		createElement(type, props, ...children) {return typeof type==='function' ? type(props||{}) : {type,props:props||{},children:children.flat(Infinity)};},
		useState(initial){return [initial,()=>{}];},
		createRoot(){return {render(value){tree=value;}};}
	};
	const wp={element,i18n:{__:s=>s}};
	const sandbox={document:{getElementById:()=>node},window:{wp},wp};
	vm.runInNewContext(source,sandbox);
	return {tree,node};
}
function walk(tree, fn) {
	if (!tree || typeof tree !== 'object') return;
	fn(tree);
	for (const c of tree.children||[]) walk(c,fn);
}
function stringify(tree) {return JSON.stringify(tree);}
test('overview is inactive and honest',()=>{
	const {tree}=mount('overview');
	assert.match(stringify(tree),/Not configured/);
	assert.match(stringify(tree),/No enabled products/);
	assert.match(stringify(tree),/Inactive/);
	assert.doesNotMatch(stringify(tree),/Demo connected/);
});
test('catalog lists only planned products and has no activation toggles',()=>{
	const {tree}=mount('products');
	assert.match(stringify(tree),/Web Analytics/);
	assert.match(stringify(tree),/Planned/);
	let checkbox=0;walk(tree,n=>{if(n.type==='input'&&n.props.type==='checkbox')checkbox++;});assert.equal(checkbox,0);
});
test('settings expose approved limits, not operational storage controls',()=>{
	const s=stringify(mount('settings').tree);
	assert.match(s,/2 MB/);assert.match(s,/1 MB/);assert.match(s,/50 MB/);
	assert.match(s,/Storage controls and tables are not implemented yet/);
	assert.match(s,/Indefinite/);assert.match(s,/Stop saving/);
});
test('diagnostics do not claim remote status or records',()=>{
	const s=stringify(mount('diagnostics').tree);
	assert.match(s,/Not loaded/);assert.match(s,/Not implemented/);
});
test('appearance form has nonce, correct action and persisted selection',()=>{
	const {tree}=mount('overview',{appearance:'dark'});
	assert.equal(tree.props['data-theme'],'dark');
	let form, nonce, select, btn;
	walk(tree,n=>{if(n.type==='form')form=n;if(n.props.name==='_wpnonce')nonce=n;if(n.type==='select')select=n;if(n.type==='button'&&n.props.type==='submit')btn=n;});
	assert.equal(form.props.action,config.actionUrl);assert.equal(nonce.props.value,'fixture');assert.equal(select.props.value,'dark');assert.equal(btn.props.disabled,true);
});
test('unpermitted or unknown views fall back to overview',()=>{
	const {tree}=mount('settings',{links:{overview:links.overview,products:links.products}});
	assert.match(stringify(tree),/Getting started/);assert.doesNotMatch(stringify(tree),/Data & Storage/);
	assert.match(stringify(mount('__proto__').tree),/Getting started/);
});
