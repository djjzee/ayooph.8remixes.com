/* Small shared speech policy; RTP/TURN/HTTPS overhead is additional to codec bitrate. */
(function(root){
 'use strict';
 const policy={normalBps:8000,weakBps:6000,packetMs:40};
 policy.bitrateFor=(loss,rtt)=>loss>=0.08||rtt>=0.8?policy.weakBps:policy.normalBps;
 policy.speechSdp=function(sdp){
  let lines=sdp.replace(/\r\n/g,'\n').trimEnd().split('\n');
  const opus=lines.map(l=>/^a=rtpmap:(\d+) opus\/48000(?:\/2)?$/i.exec(l)?.[1]).filter(Boolean);
  if(!opus.length)return sdp;
  const keys=new Set(['maxaveragebitrate','maxplaybackrate','sprop-maxcapturerate','stereo','sprop-stereo','useinbandfec','usedtx']);
  for(const pt of opus){const prefix=`a=fmtp:${pt} `,index=lines.findIndex(l=>l.startsWith(prefix));const old=index<0?[]:lines[index].slice(prefix.length).split(';').map(p=>p.trim()).filter(p=>p&&!keys.has(p.split('=')[0].toLowerCase()));const updated=prefix+old.concat(['maxaveragebitrate=8000','maxplaybackrate=16000','sprop-maxcapturerate=16000','stereo=0','sprop-stereo=0','useinbandfec=1','usedtx=1']).join(';');if(index<0)lines.splice(lines.findIndex(l=>l.startsWith(`a=rtpmap:${pt} `))+1,0,updated);else lines[index]=updated;}
  let audio=false,result=[];for(const line of lines){if(line.startsWith('m=')){if(audio)result.push('a=ptime:40');audio=line.startsWith('m=audio ');}if(!(audio&&(line.startsWith('a=ptime:')||line.startsWith('a=maxptime:'))))result.push(line);}if(audio)result.push('a=ptime:40');return result.join('\r\n')+'\r\n';
 };
 root.AyooVoice=policy;if(typeof module!=='undefined')module.exports=policy;
})(typeof window!=='undefined'?window:globalThis);
