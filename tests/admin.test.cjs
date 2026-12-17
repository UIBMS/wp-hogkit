const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const source = fs.readFileSync(path.join(__dirname, '../assets/admin/admin.js'), 'utf8');
const links = Object.fromEntries(['overview','analytics','heatmaps','products','settings','diagnostics'].map(v=>[v, '/wp-admin/admin.php?page=wp-hogkit&view='+v]));
const webAnalytics = {id:'web-analytics',name:'Web Analytics',description:'Website traffic and audience reports',group:'analytics',implementation:'installed',intent:'disabled',configuration:'incomplete',remote:'unknown',collection:'off',reporting:'unconfigured',adminRuntime:'inactive',reason:'disabled'};
const plannedProduct = {id:'session-replay',name:'Session Replay',description:'Session recordings',group:'analytics',implementation:'planned',intent:'disabled',configuration:'incomplete',remote:'unknown',collection:'off',reporting:'unconfigured',adminRuntime:'inactive',reason:'planned'};
const heatmapsProduct = {...webAnalytics,id:'heatmaps',name:'Heatmaps',description:'Page interactions and scroll depth'};
const config = {productGroups:{analytics:'Analytics'},products:[webAnalytics,heatmapsProduct,plannedProduct],enabledCount:0,contract:1,version:'0.0.5',moduleSettingsAvailable:true,connection:{state:'unconfigured',vaultAvailable:true,canRemove:false,canReplace:true},connectionAction:{url:'/wp-admin/admin-post.php',nonce:'connect-fixture',secure:true},moduleAction:{url:'/wp-admin/admin-post.php',nonce:'module-fixture'},view:'overview',appearance:'auto',links,appearanceAction:{url:'/wp-admin/admin-post.php',nonce:'fixture'},storage:{cache_bytes:2000000,diagnostics_bytes:1000000,history_bytes:50000000}};
function mount(view, patch={}, raw=undefined) {
	let tree;
	const node={dataset:{config:raw === undefined ? JSON.stringify({...config,view,...patch}) : raw}};
	const element = {
		createElement(type, props, ...children) {return typeof type==='function' ? type(props||{}) : {type,props:props||{},children:children.flat(Infinity)};},
		useState(initial){return [initial,()=>{}];},
		useEffect(){},
		createRoot(){return {render(value){tree=value;}};}
	};
	const wp={element,i18n:{__:s=>s}};
	const sandbox={document:{getElementById:()=>node},window:{wp,location:{href:'https://test.invalid/wp-admin/admin.php',origin:'https://test.invalid'}},wp,URL};
	vm.runInNewContext(source.replace(/\}\(\)\);\s*$/, "window.testHelpers = { formatMetricValue, validDigest, requestAnalytics, validWorldMap, countrySeries, mapSaturation, WorldMapSVG }; }());"),sandbox);
	return {tree,node,helpers:sandbox.window.testHelpers,window:sandbox.window};
}
function walk(tree, fn) {
	if (!tree || typeof tree !== 'object') return;
	fn(tree);
	for (const c of tree.children||[]) walk(c,fn);
}
function stringify(tree) {return JSON.stringify(tree);}
test('overview is inactive and honest',()=>{
	const {tree}=mount('overview');
	assert.match(stringify(tree),/No active product widgets/);
	assert.doesNotMatch(stringify(tree),/Products enabled/);
	assert.doesNotMatch(stringify(tree),/Demo connected/);
});
test('Product Center distinguishes the first installed product from planned products',()=>{
	const {tree}=mount('products');
	assert.match(stringify(tree),/Web Analytics/);
	assert.match(stringify(tree),/Disabled/);
	assert.match(stringify(tree),/Heatmaps/);
	assert.match(stringify(tree),/Planned/);
	let forms=0;walk(tree,n=>{if(n.type==='form'&&n.children.some(child=>child?.props?.name==='module_id'))forms++;});assert.equal(forms,2);
	let checkbox=0;walk(tree,n=>{if(n.type==='input'&&n.props.type==='checkbox')checkbox++;});assert.equal(checkbox,0);
});
test('settings expose approved limits, not operational storage controls',()=>{
	const s=stringify(mount('settings').tree);
	assert.match(s,/2 MB/);assert.match(s,/1 MB/);assert.match(s,/50 MB/);
	assert.match(s,/Report caching is active/);
	assert.match(s,/Indefinite/);assert.match(s,/Stop saving/);
});
test('diagnostics do not claim remote status or records',()=>{
	const s=stringify(mount('diagnostics').tree);
	assert.match(s,/Excluded from admin pages/);assert.match(s,/Not implemented/);
});
test('appearance form has nonce, correct action and persisted selection',()=>{
	const {tree}=mount('overview',{appearance:'dark',links:{overview:links.overview,products:links.products}});
	assert.equal(tree.props['data-theme'],'dark');
	let form, nonce, select, btn;
	walk(tree,n=>{if(n.type==='form')form=n;if(n.props.name==='_wpnonce')nonce=n;if(n.type==='select')select=n;if(n.type==='button'&&n.props.type==='submit')btn=n;});
	assert.equal(form.props.action,'https://test.invalid/wp-admin/admin-post.php');assert.equal(nonce.props.value,'fixture');assert.equal(select.props.value,'dark');assert.equal(btn.props.disabled,true);
});
test('unpermitted or unknown views fall back to overview',()=>{
	const {tree}=mount('settings',{links:{overview:links.overview,products:links.products}});
	assert.match(stringify(tree),/No active product widgets/);assert.doesNotMatch(stringify(tree),/Data & Storage/);
	assert.match(stringify(mount('__proto__').tree),/No active product widgets/);
});

test('catalog and enabled count are sourced from server metadata',()=>{
	const custom={...plannedProduct,id:'fixture',name:'Server-only product',implementation:'installed',intent:'enabled',adminRuntime:'blocked',reason:'configuration_incomplete'};
	const {tree}=mount('products',{products:[custom],enabledCount:1});
	const s=stringify(tree);
	assert.match(s,/Server-only product/);
	assert.match(s,/Setup required/);
	assert.match(s,/Products enabled/);
	assert.doesNotMatch(s,/Web Analytics/);
	assert.doesNotMatch(s,/Admin ready/);
});
test('catalog exposes distinct runtime states without activation controls',()=>{
	const variants=[
		['disabled','inactive','disabled','Disabled'],
		['enabled','blocked','dependency_inactive','Dependency unavailable'],
		['enabled','faulted','module_start_failed','Startup failed'],
		['enabled','active','ready','Admin ready']
	];
	for(const [intent,adminRuntime,reason,label] of variants){
		const {tree}=mount('products',{products:[{...plannedProduct,implementation:'installed',intent,adminRuntime,reason}],enabledCount:intent==='enabled'?1:0});
		assert.match(stringify(tree),new RegExp(label));
		let inputs=0;walk(tree,n=>{if(n.type==='input'&&n.props.type==='checkbox')inputs++;});assert.equal(inputs,0);
	}
});
test('missing catalog and count are unavailable, not fabricated',()=>{
	const {tree}=mount('products',{products:undefined,productGroups:undefined,enabledCount:undefined});
	assert.match(stringify(tree),/Product catalog unavailable/);
	assert.match(stringify(tree),/Product status unavailable/);
	assert.doesNotMatch(stringify(tree),/No enabled products/);
});

test('malformed or unsupported bootstrap fails with a safe message',()=>{
	for(const raw of ['null','{bad','[]','42','"text"','{}']){
		const {node,tree}=mount('overview',{},raw);
		assert.equal(tree,undefined);
		assert.match(node.textContent,/configuration could not be loaded/);
	}
	for(const patch of [{contract:2},{links:undefined},{links:{...links,products:'javascript:alert(1)'}},{links:{...links,overview:'https://other.invalid/'}}]){
		assert.match(mount('overview',patch).node.textContent,/configuration could not be loaded/);
	}
});
test('invalid catalog is unavailable rather than throwing or showing false counts',()=>{
	for(const patch of [{products:[null]},{products:[{}]},{products:[plannedProduct,plannedProduct]},{productGroups:{other:'Other'}},{enabledCount:42}]){
		const s=stringify(mount('products',patch).tree);
		assert.match(s,/Product catalog unavailable/);
		assert.match(s,/Product status unavailable/);
		assert.doesNotMatch(s,/No enabled products/);
	}
});
test('missing or malformed storage has honest recoverable message',()=>{
	for(const storage of [undefined,null,{}, {cache_bytes:-1, diagnostics_bytes:1, history_bytes:2},{cache_bytes:'2',diagnostics_bytes:1,history_bytes:2}]){
		const s=stringify(mount('settings',{storage}).tree);
		assert.match(s,/Storage configuration unavailable/);
		assert.doesNotMatch(s,/NaN/);
	}
});
test('appearance form only exists with a valid same-origin action and nonce',()=>{
	for(const appearanceAction of [undefined,null,{url:'javascript:alert(1)',nonce:'fixture'},{url:'https://other.invalid/',nonce:'fixture'},{url:'/admin-post.php',nonce:''}]){
		let formCount=0;walk(mount('overview',{appearanceAction,links:{overview:links.overview,products:links.products}}).tree,n=>{if(n.type==='form')formCount++});
		assert.equal(formCount,0);
	}
});

test('connection forms submit only to local admin and never preload an API key',()=>{
	const {tree}=mount('settings');
	const s=stringify(tree);
	assert.match(s,/Verify & save connection/); assert.match(s,/project:read/); assert.match(s,/web_analytics:read/);
	let password, form;
	walk(tree,n=>{if(n.type==='input'&&n.props.name==='api_key')password=n;if(n.type==='form'&&n.props.className==='hk-connection-form')form=n;});
	assert.equal(password.props.type,'password');assert.equal(password.props.value,undefined);assert.equal(password.props.defaultValue,undefined);
	assert.equal(form.props.action,'https://test.invalid/wp-admin/admin-post.php');
	assert.match(s,/connect-fixture/);
});
test('saved connection is historical verification, not live status; retest and remove use separate forms',()=>{
	const connection={state:'saved',region:'eu',projectId:'123',verifiedAt:'2026-12-16 12:00:00',trackingReady:true,vaultAvailable:true,canReplace:true,canRemove:true,apiKey:'never-export',ciphertext:'never-export'};
	const s=stringify(mount('settings',{connection,connectionNotice:'verified'}).tree);
	assert.match(s,/Saved · verified at setup/);assert.match(s,/Test & sync tracking/);assert.match(s,/Remove local connection/);
	assert.match(s,/public tracking token synchronized/);assert.doesNotMatch(s,/never-export/);
	const summary=stringify(mount('overview',{connection}).tree);
	assert.match(summary,/No active product widgets/);assert.doesNotMatch(summary,/2026-12-16 12:00:00|Remove local connection/);
});
test('invalid connection config, unsafe action and HTTP credential entry fail closed',()=>{
	for (const connectionAction of [null,{url:'https://other.invalid/',nonce:'x',secure:true},{url:'javascript:alert(1)',nonce:'x',secure:true}]){
		const s=stringify(mount('settings',{connectionAction}).tree);assert.match(s,/Connection configuration unavailable/);assert.doesNotMatch(s,/api_key/);
	}
	const {tree}=mount('settings',{connectionAction:{...config.connectionAction,secure:false}});
	let fieldset;walk(tree,n=>{if(n.type==='fieldset')fieldset=n;});assert.equal(fieldset.props.disabled,true);
	assert.match(stringify(tree),/HTTPS is required/);
	assert.match(stringify(mount('settings',{connection:{state:'saved',region:'arbitrary',projectId:'1'},connectionNotice:'unrecognized'}).tree),/Connection configuration unavailable/);
});

test('dashboard renders registered active widget and preserves old overview route',()=>{
	const product={...webAnalytics,intent:'enabled',configuration:'configured',adminRuntime:'active',reason:'ready'};
	const widget={id:'web-analytics:traffic',module:'web-analytics',kind:'analytics-summary',view:'analytics',label:'Web Analytics',visible:true,field:'widget_'+'a'.repeat(64)};
	const patch={products:[product,plannedProduct],enabledCount:1,activeWorkspaces:{analytics:'Web Analytics'},widgets:[widget],analytics:{enabled:true,moduleSettingsAvailable:true,connectionState:'saved',nonce:'fixture',action:'/wp-admin/admin-ajax.php'}};
	const s=stringify(mount('overview',patch).tree);
	assert.match(s,/Dashboard/);assert.match(s,/Last 7 complete days/);assert.match(s,/Open Analytics/);assert.doesNotMatch(s,/Getting started/);
	const hidden=stringify(mount('overview',{...patch,widgets:[{...widget,visible:false}]}).tree);
	assert.match(hidden,/All dashboard widgets are hidden/);assert.doesNotMatch(hidden,/Last 7 complete days/);
});
test('dashboard settings show onboarding and own-user preferences',()=>{
	const patch={activeWorkspaces:{},widgets:[],dashboardPreferences:{landing:'auto',url:'/wp-admin/admin-post.php',nonce:'dashboard-fixture'}};
	const s=stringify(mount('settings',patch).tree);
	assert.match(s,/Getting started/);assert.match(s,/Landing page/);assert.match(s,/Automatic · last visited product/);assert.match(s,/Save dashboard preferences/);
});


test('metric display rejects invalid values instead of inventing zero or NaN',()=>{
	const {helpers}=mount('overview');
	assert.equal(helpers.formatMetricValue('bounceRate',null),'—');
	assert.equal(helpers.formatMetricValue('bounceRate','invalid'),'—');
	assert.equal(helpers.formatMetricValue('bounceRate',0),'0.0%');
	assert.equal(helpers.formatMetricValue('visitors',false),'—');
	assert.equal(helpers.formatMetricValue('visitors',0),'0');
});
test('digest requires valid aggregate data and safe list items',()=>{
	const {helpers}=mount('overview');
	const report={metrics:{visitors:0,pageviews:0,sessions:0,averageSessionDuration:'—',bounceRate:'—'},comparison:{},range:{},generatedAtUtc:'2026-12-17 01:00:00',notes:[],topPages:[],topSources:[],goals:[]};
	assert.equal(helpers.validDigest(report),true);
	assert.equal(helpers.validDigest({...report,metrics:{...report.metrics,visitors:'bad'}}),false);
	assert.equal(helpers.validDigest({...report,notes:'bad'}),false);
	assert.equal(helpers.validDigest({...report,topPages:[null]}),false);
});
test('shared request boundary hides raw exceptions and retains safe HTTP errors',async()=>{
	const {helpers,window}=mount('overview');
	window.URLSearchParams=URLSearchParams;
	const analytics={nonce:'fixture',action:'/wp-admin/admin-ajax.php'};
	window.fetch=async()=>{throw new Error('fixture-private');};
	await assert.rejects(helpers.requestAnalytics(analytics,{}),/could not reach PostHog/);
	window.fetch=async()=>({ok:true,json:async()=>{throw new Error('fixture-private');}});
	await assert.rejects(helpers.requestAnalytics(analytics,{}),/unreadable report response/);
	window.fetch=async()=>({ok:false,json:async()=>({success:false,data:{code:'forbidden',http_status:403}})});
	await assert.rejects(helpers.requestAnalytics(analytics,{}),/web_analytics:read.*403/);
});

test('official PostHog vectors, ISO matching, saturation and accessible selection', () => {
	const { helpers } = mount('overview');
	const map = JSON.parse(fs.readFileSync(path.join(__dirname, '../assets/admin/world-countries.json'), 'utf8'));
	assert.equal(helpers.validWorldMap(map), true);
	assert.equal(map.reduce((sum, country) => sum + country.paths.length, 0), 2064);
	assert.equal(helpers.validWorldMap(map.slice(1)), false);
	assert.equal(helpers.validWorldMap([{id:'CY', name:'Cyprus', paths:[{d:'<script>'}]}]), false);
	const breakdown = ['CY', 'Turkey', 'Ivory Coast', 'Georgia'].map(name => ({ name, ranges: {7:{visitors:8,pageviews:20,sessions:9}} }));
	const mapped = helpers.countrySeries(map, breakdown, 7, 'pageviews');
	for (const id of ['CY','TR','CI','GE']) assert.equal(mapped.find(country => country.id === id).value, 20);
	assert.equal(mapped.find(country => country.id === 'US').row, undefined);
	assert.equal(helpers.mapSaturation(0, 100), 0.2);
	assert.equal(helpers.mapSaturation(100, 100), 1);
	let selected;
	const svg = helpers.WorldMapSVG({countries:mapped, maximum:20, selected:'', onSelect:name => { selected=name; }, metricLabel:'pageviews'});
	assert.equal(svg.props.viewBox, '0 0 2754 1200');
	assert.equal(svg.children.length, 240);
	const cyprus = svg.children.find(node => node.props.key === 'CY');
	assert.match(cyprus.props['aria-label'], /Cyprus: 20 pageviews/);
	cyprus.props.onKeyDown({key:'Enter', preventDefault(){ }});
	assert.equal(selected, 'Cyprus');
	cyprus.props.onClick();
	assert.equal(selected, 'Cyprus');
});

test('Heatmaps report stays local and advanced choices are in Settings',()=>{
 const {tree}=mount('heatmaps',{heatmaps:{enabled:true,available:true,analyticsEnabled:true,trackingReady:true,base:'https://eu.posthog.com/project/123',home:'https://test.invalid/',pages:[{label:'Home',url:'https://test.invalid/'}]},activeWorkspaces:{heatmaps:'Heatmaps'}});
 const hrefs=[];walk(tree,n=>{if(n.type==='a')hrefs.push(n.props.href);});
 assert.ok(hrefs.some(href=>href.endsWith('#hk-heatmap-settings')));
 assert.ok(!hrefs.some(href=>href.includes('posthog.com')));
 assert.doesNotMatch(stringify(tree),/Aggregation|Viewport accuracy|Fixed elements|Exclude test accounts|Manage collection|Load heatmap|phc_|phx_/);
 const settingsTree=mount('settings',{heatmapPreferenceAction:{url:'/wp-admin/admin-post.php',nonce:'heatmap-fixture'},connection:{state:'saved',region:'eu',projectId:'123',verifiedAt:'2026-12-17 10:00:00',trackingReady:true,vaultAvailable:true,canRemove:true,canReplace:true},heatmapPreferences:{aggregation:'unique_visitors',accuracy:80,palette:'red',fixedMode:'hidden',excludeTest:true}}).tree;
 const settingsHrefs=[];walk(settingsTree,n=>{if(n.type==='a')settingsHrefs.push(n.props.href);});
 assert.ok(settingsHrefs.includes('https://eu.posthog.com/project/123/settings/environment-heatmaps'));
 assert.ok(settingsHrefs.includes('https://eu.posthog.com/project/123/toolbar'));
 assert.match(stringify(settingsTree),/Save heatmap preferences/);
});
test('mobile menu has an accessible collapsed toggle and active page',()=>{
 const {tree}=mount('heatmaps');
 let toggle, active; walk(tree,n=>{if(n.props.id==='hk-nav-toggle')toggle=n;if(n.props['aria-current']==='page')active=n;});
 assert.equal(toggle.props['aria-expanded'],false);
 assert.equal(toggle.props['aria-controls'],'hk-primary-nav');
 assert.match(stringify(active),/Heatmaps/);
});
test('Heatmaps fails closed for invalid PostHog host and allows disabled collection to be viewed',()=>{
 const options={enabled:true,available:true,analyticsEnabled:true,trackingReady:true,base:'https://bad.invalid/project/123',home:'https://test.invalid/',pages:[]};
 assert.match(stringify(mount('heatmaps',{heatmaps:options}).tree),/Connection required/);
 assert.match(stringify(mount('heatmaps',{heatmaps:{...options,base:'https://eu.posthog.com/project/123',enabled:false,action:'/wp-admin/admin-ajax.php',nonce:'fixture'}}).tree),/Collection is not enabled locally/);
});
