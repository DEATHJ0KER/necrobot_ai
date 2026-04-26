; NECROBOT mIRC client-first script (strict, lightweight, event-driven)
; Pipeline: mIRC -> TCP socket -> orchestrator -> AI -> mIRC
; mIRC remains UI/trigger only: no AI logic in client.
;
; Line-based protocol to orchestrator:
; request : CID|TARGET|NICK|MODE|PROMPT
; response: CID|OK|TEXT
;           CID|ERR|MESSAGE

alias ai.init {
  set %ai.host 127.0.0.1
  set %ai.port 5051
  set %ai.botnick $me
  set %ai.cooldown_target 4
  set %ai.max_input 700
  set %ai.max_output 350
  set %ai.rl_window 30
  set %ai.rl_max 5
  set %ai.dup_window 20
  set %ai.default_mode neutral
  echo -a [AI] init: %ai.host $+ : $+ %ai.port | default_mode=%ai.default_mode
}

alias ai.status {
  echo -a [AI] bot=%ai.botnick host=%ai.host port=%ai.port rl=%ai.rl_max/ $+ %ai.rl_window $+ s cd_target=%ai.cooldown_target dup=%ai.dup_window $+ s default=%ai.default_mode
}

alias -l ai.cid return $+($ticks,_,$rand(1000,9999))

alias -l ai.safe.text {
  var %t = $strip($1-)
  %t = $regsubex(%t,/[^ -~]/g, )
  %t = $replace(%t,|,/)
  %t = $remove(%t,$chr(9),$chr(10),$chr(13))
  while ($pos(%t,$chr(32) $+ $chr(32),1)) %t = $replace(%t,$chr(32) $+ $chr(32),$chr(32))
  return $trim(%t)
}

alias -l ai.clean.reply {
  var %r = $ai.safe.text($1-)
  if ($left(%r,1) == {) return Invalid service response.
  if ($left(%r,1) == [) return Invalid service response.
  return %r
}

alias -l ai.reply.split {
  var %target = $1, %text = $2-, %lim = $iif(%ai.max_output isnum,%ai.max_output,350)
  if (!%target) return
  while ($len(%text) > 0) {
    if ($len(%text) <= %lim) { msg %target %text | break }
    var %chunk = $left(%text,%lim), %cut = $pos(%chunk,$chr(32),-1)
    if (%cut <= 0) %cut = %lim
    msg %target $left(%text,%cut)
    %text = $mid(%text,$calc(%cut + 1))
  }
}

alias -l ai.mode.valid {
  var %m = $lower($1)
  if ($istok(neutral,friendly,sarcastic,dark,euphoric,coder,chaos,%m,44)) return 1
  return 0
}

alias -l ai.mode.get {
  ; Priority: user-specific -> channel-specific -> default
  ; $1 requester, $2 target
  var %userKey = $+($network,.,$1)
  var %chanKey = $+($network,.,$2)
  var %userMode = $($+(%,ai.mode.user.,%userKey),2)
  var %chanMode = $($+(%,ai.mode.chan.,%chanKey),2)

  if ($ai.mode.valid(%userMode)) return %userMode
  if ($ai.mode.valid(%chanMode)) return %chanMode
  return %ai.default_mode
}

alias -l ai.mode.set.user {
  ; $1 requester, $2 mode
  var %requester = $1, %m = $lower($2)
  if (!$ai.mode.valid(%m)) %m = %ai.default_mode
  set $+(%,ai.mode.user.,$+($network,.,%requester)) %m
  return %m
}

alias -l ai.mode.set.chan {
  ; $1 target, $2 mode
  var %target = $1, %m = $lower($2)
  if (!$ai.mode.valid(%m)) %m = %ai.default_mode
  set $+(%,ai.mode.chan.,$+($network,.,%target)) %m
  return %m
}

alias -l ai.cooldown.target.ok {
  var %k = $+($network,.,$1)
  var %last = $($+(%,ai.cd.target.,%k),2)
  if ((%last != $null) && (($ctime - %last) < %ai.cooldown_target)) return 0
  set $+(%,ai.cd.target.,%k) $ctime
  return 1
}

alias -l ai.ratelimit.ok {
  var %k = $+($network,.,$1,.,$2)
  var %startVar = $+(%,ai.rl.start.,%k)
  var %countVar = $+(%,ai.rl.count.,%k)
  var %start = $(%startVar,2)
  var %count = $(%countVar,2)

  if (%start == $null) { set %startVar $ctime | set %countVar 1 | return 1 }
  if (($ctime - %start) >= %ai.rl_window) { set %startVar $ctime | set %countVar 1 | return 1 }
  if (%count >= %ai.rl_max) return 0
  inc %countVar
  return 1
}

alias -l ai.duplicate.ok {
  var %k = $+($network,.,$1,.,$2)
  var %pVar = $+(%,ai.last.prompt.,%k)
  var %tVar = $+(%,ai.last.prompt.ts.,%k)
  var %lastP = $(%pVar,2)
  var %lastT = $(%tVar,2)
  var %nowP = $lower($3-)

  if ((%lastP == %nowP) && (%lastT != $null) && (($ctime - %lastT) < %ai.dup_window)) return 0
  set %pVar %nowP
  set %tVar $ctime
  return 1
}

alias -l ai.pending.user.exists {
  var %k = $+($network,.,$1,.,$2)
  if ($($+(%,ai.pending.user.,%k),2) != $null) return 1
  return 0
}

alias -l ai.pending.user.set {
  set $+(%,ai.pending.user.,$+($network,.,$1,.,$2)) $3
}

alias -l ai.pending.user.clear {
  unset $+(%,ai.pending.user.,$+($network,.,$1,.,$2))
}

alias ai.ask {
  ; usage: /ai.ask <target> <requester_nick> <prompt>
  var %target = $1
  var %requester = $2
  var %prompt = $ai.safe.text($3-)

  if ((%target == $null) || (%requester == $null) || (%prompt == $null)) return
  if ($len(%prompt) > %ai.max_input) { ai.reply.split %target [AI] Prompt too long (max %ai.max_input chars). | return }

  if (!$ai.cooldown.target.ok(%target)) return
  if (!$ai.ratelimit.ok(%requester,%target)) { ai.reply.split %target [AI] Too many requests from %requester (rate limit). | return }
  if (!$ai.duplicate.ok(%requester,%target,%prompt)) return
  if ($ai.pending.user.exists(%requester,%target)) { ai.reply.split %target [AI] %requester $+ , wait for the previous response. | return }

  var %cid = $ai.cid
  var %sock = $+(ai.,%cid)
  var %mode = $ai.mode.get(%requester,%target)

  set $+(%,ai.pending.target.,%cid) %target
  set $+(%,ai.pending.req.,%cid) %requester
  set $+(%,ai.pending.mode.,%cid) %mode
  set $+(%,ai.pending.prompt.,%cid) %prompt
  ai.pending.user.set %requester %target %cid

  sockopen %sock %ai.host %ai.port
  .timerAI_TO_ $+ %cid 1 10 ai.timeout %cid
}

alias -l ai.cleanup.pending {
  var %cid = $1
  var %target = $($+(%,ai.pending.target.,%cid),2)
  var %requester = $($+(%,ai.pending.req.,%cid),2)

  if ((%target != $null) && (%requester != $null)) ai.pending.user.clear %requester %target

  unset $+(%,ai.pending.target.,%cid)
  unset $+(%,ai.pending.req.,%cid)
  unset $+(%,ai.pending.mode.,%cid)
  unset $+(%,ai.pending.prompt.,%cid)
}

alias -l ai.timeout {
  var %cid = $1
  var %target = $($+(%,ai.pending.target.,%cid),2)
  if (%target != $null) ai.reply.split %target [AI] request timeout (# $+ %cid $+ ).
  sockclose $+(ai.,%cid)
  ai.cleanup.pending %cid
}

on *:SOCKOPEN:ai.*:{
  var %cid = $remove($sockname,ai.)
  var %target = $($+(%,ai.pending.target.,%cid),2)
  var %requester = $($+(%,ai.pending.req.,%cid),2)
  var %mode = $($+(%,ai.pending.mode.,%cid),2)
  var %prompt = $($+(%,ai.pending.prompt.,%cid),2)

  if (($sockerr > 0) || (%target == $null) || (%requester == $null) || (%mode == $null) || (%prompt == $null)) {
    if (%target != $null) ai.reply.split %target [AI] orchestrator connection error.
    sockclose $sockname
    ai.cleanup.pending %cid
    return
  }

  sockwrite -n $sockname $+(%cid,|,%target,|,%requester,|,%mode,|,%prompt)
}

on *:SOCKREAD:ai.*:{
  var %line
  sockread %line
  if (%line == $null) return

  var %cid = $gettok(%line,1,124)
  var %status = $upper($gettok(%line,2,124))
  var %payload = $gettok(%line,3-,124)
  var %target = $($+(%,ai.pending.target.,%cid),2)

  if (%target == $null) { sockclose $sockname | return }
  .timerAI_TO_ $+ %cid off

  if (%status == OK) ai.reply.split %target [AI] $ai.clean.reply(%payload)
  else ai.reply.split %target [AI] error: $ai.clean.reply($iif(%payload == $null,request failed,%payload))

  sockclose $sockname
  ai.cleanup.pending %cid
}

on *:SOCKCLOSE:ai.*:{
  var %cid = $remove($sockname,ai.)
  .timerAI_TO_ $+ %cid off
}

alias -l ai.handle.request {
  ; $1 requester, $2 target, $3- prompt
  var %requester = $1
  var %target = $2
  var %prompt = $ai.safe.text($3-)
  if ((%prompt == $null) || (%prompt == !) || (%prompt == ?)) return
  ai.ask %target %requester %prompt
}

alias -l ai.handle.mode {
  ; $1 requester, $2 target, $3 mode
  var %requester = $1, %target = $2, %asked = $lower($3)
  if (%asked == $null) {
    ai.reply.split %target [AI] %requester $+ : current mode = $ai.mode.get(%requester,%target)
    return
  }

  var %applied = $ai.mode.set.user(%requester,%asked)
  if (%applied != %asked) ai.reply.split %target [AI] %requester $+ : invalid mode, using neutral.
  else ai.reply.split %target [AI] %requester $+ : user mode = %applied.
}

alias -l ai.handle.modechan {
  ; $1 requester, $2 target, $3 mode (client owner only, abuse prevention)
  var %requester = $1, %target = $2, %asked = $lower($3)
  if (%requester != $me) return

  if (%asked == $null) {
    ai.reply.split %target [AI] channel mode = $ai.mode.get(dummy,%target)
    return
  }

  var %applied = $ai.mode.set.chan(%target,%asked)
  if (%applied != %asked) ai.reply.split %target [AI] invalid channel mode, using neutral.
  else ai.reply.split %target [AI] channel mode = %applied.
}

; Trigger 1: comando esplicito !ai
on *:TEXT:!ai *:#:{
  if (%ai.host == $null) ai.init
  ai.handle.request $nick # $2-
}

; Trigger 2: direct bot mention: "BotNick: question"
on *:TEXT:*:#:{
  if (%ai.host == $null) ai.init
  if ($left($1-, $len(%ai.botnick) + 1) != $+(%ai.botnick,:)) return
  var %q = $mid($1-, $calc($len(%ai.botnick) + 2))
  ai.handle.request $nick # %q
}

; User mode command
on *:TEXT:!mode *:#:{
  if (%ai.host == $null) ai.init
  ai.handle.mode $nick # $2
}

; Channel mode command (client owner)
on *:TEXT:!modechan *:#:{
  if (%ai.host == $null) ai.init
  if ($nick != $me) return
  ai.handle.modechan $nick # $2
}

; Local info commands (client owner)
on *:TEXT:!aistatus:#:{ if ($nick == $me) ai.status }
on *:TEXT:!aihelp:#:{ if ($nick == $me) ai.reply.split # [AI] commands: !mode <name> | !ai <text> | %ai.botnick $+ : <text> }
