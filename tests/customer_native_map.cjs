const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const file='C:/Users/Jonathan Castillo/AndroidStudioProjects/Ayoocustomerapp/app/src/main/assets/customer-map.html';
const source=fs.readFileSync(file,'utf8').match(/<script>([\s\S]*?)<\/script>/)[1];
let output=[],confirmed,lookup;
class Map {constructor(){this.center={lat:14,lng:120}}getCenter(){return this.center}panTo(p){this.center=p}setZoom(){}addListener(){}}
class Marker {constructor(options){Object.assign(this,options)}addListener(){}setPosition(p){this.position=p}getPosition(){return this.position}}
const ctx={window:{initial:{address:'Saved address',lat:8,lng:124},mapKey:'fixture'},document:{getElementById:()=>({}),createElement:()=>({}),head:{append(){}}},RiderAddress:{selected:s=>output.push(JSON.parse(s)),resolved:s=>confirmed=JSON.parse(s)},google:{maps:{Marker,RenderingType:{RASTER:"RASTER"},Geocoder:class{geocode(){return new Promise(resolve=>lookup=resolve)}},importLibrary:async name=>name==='maps'?{Map}:name==='marker'?{AdvancedMarkerElement:Marker}:{AutocompleteSessionToken:class{},AutocompleteSuggestion:{fetchAutocompleteSuggestions:async()=>({suggestions:[]})}}}},setTimeout:()=>1,clearTimeout(){},console};
ctx.window=Object.assign(ctx,ctx.window);vm.createContext(ctx);vm.runInContext(source,ctx);
(async()=>{
await ctx.initMap();ctx.confirmRiderAddress();assert.equal(confirmed.address,'Saved address');
ctx.setAddressText('New address');ctx.confirmRiderAddress();assert.ok(confirmed.error,'typing must invalidate saved coordinates');
const reverse=ctx.setRiderLocation(9,125);lookup({results:[{formatted_address:'New pin address',address_components:[{types:['country'],short_name:'PH'}]}]});await reverse;ctx.confirmRiderAddress();assert.equal(confirmed.address,'New pin address');assert.equal(confirmed.lat,9);
const stale=ctx.setRiderLocation(10,126);const oldLookup=lookup;ctx.setAddressText('More recent text');oldLookup({results:[{formatted_address:'Stale address',address_components:[{types:['country'],short_name:'PH'}]}]});await stale;ctx.confirmRiderAddress();assert.ok(confirmed.error);assert.equal(output.at(-1).address,'More recent text');
const foreign=ctx.setRiderLocation(1,1);lookup({results:[{formatted_address:'Foreign',address_components:[{types:['country'],short_name:'US'}]}]});await foreign;ctx.confirmRiderAddress();assert.ok(confirmed.error);
console.log('PASS: restore, typing invalidation, draggable pin reverse address, stale lookup protection, PH bounds.');
})().catch(e=>{console.error(e);process.exitCode=1});
