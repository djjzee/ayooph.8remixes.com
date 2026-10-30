$ErrorActionPreference='Stop'
$env:JAVA_HOME='C:\Users\Jonathan Castillo\.jdks\jbr-21.0.11'
$projects=@('C:\Users\Jonathan Castillo\AndroidStudioProjects\Ayoocustomerapp','C:\Users\Jonathan Castillo\AndroidStudioProjects\Ayoovendorapp','C:\Users\Jonathan Castillo\AndroidStudioProjects\Ayooriderapp')
foreach($project in $projects){
 Push-Location -LiteralPath $project
 try{
  & ./gradlew.bat :app:assembleDebug --offline --no-daemon
  if($LASTEXITCODE -ne 0){throw "Android build failed: $project"}
 }finally{Pop-Location}
}
