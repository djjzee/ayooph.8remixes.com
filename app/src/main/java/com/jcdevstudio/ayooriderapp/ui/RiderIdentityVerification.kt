package com.jcdevstudio.ayooriderapp.ui

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.Matrix
import android.graphics.Paint
import android.graphics.Rect
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageProxy
import androidx.camera.view.CameraController
import androidx.camera.view.LifecycleCameraController
import androidx.camera.view.PreviewView
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.core.content.ContextCompat
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.face.Face
import com.google.mlkit.vision.face.FaceDetection
import com.google.mlkit.vision.face.FaceDetectorOptions
import com.google.mlkit.vision.face.FaceLandmark
import com.jcdevstudio.ayooriderapp.R
import com.jcdevstudio.ayooriderapp.core.biometric.FaceEmbeddingEngine
import com.jcdevstudio.ayooriderapp.core.network.RiderApiClient
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.io.ByteArrayOutputStream
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean
import kotlin.math.abs
import kotlin.math.max
import kotlin.math.sqrt

private val IdentityPink = Color(0xFFFF0AAF)
private val IdentityPinkDeep = Color(0xFFE5009A)
private val IdentityGreen = Color(0xFF168B56)

private data class CapturedIdentityFrame(
    val embedding: List<Double>,
    val imageBase64: String?
)

@Composable
internal fun RiderIdentityVerificationDialog(
    token: String,
    onDismiss: () -> Unit,
    onVerified: () -> Unit
) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val scope = rememberCoroutineScope()
    var cameraGranted by remember {
        mutableStateOf(ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED)
    }
    var challengeId by remember { mutableStateOf<String?>(null) }
    var mode by remember { mutableStateOf("verify") }
    var steps by remember { mutableStateOf(listOf("left", "right", "up", "down")) }
    var stepIndex by remember { mutableIntStateOf(0) }
    var loading by remember { mutableStateOf(true) }
    var submitting by remember { mutableStateOf(false) }
    var success by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var startedAt by remember { mutableLongStateOf(System.currentTimeMillis()) }
    var poseSince by remember { mutableLongStateOf(0L) }
    var centeredSince by remember { mutableLongStateOf(0L) }
    var lastIdentitySampleAt by remember { mutableLongStateOf(0L) }
    var identityReady by remember { mutableStateOf(false) }
    var identityEmbedding by remember { mutableStateOf<List<Double>?>(null) }
    var registrationPrepared by remember { mutableStateOf(false) }
    val enrollmentImages = remember { mutableMapOf<String, String>() }
    val poseEmbeddings = remember { mutableMapOf<String, List<Double>>() }
    val identitySamples = remember { mutableListOf<List<Double>>() }

    val permissionLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {
        cameraGranted = it
        if (!it) error = "Camera permission is required for rider identity verification."
    }

    LaunchedEffect(Unit) {
        try {
            val challenge = RiderApiClient.startIdentityChallenge(token)
            if (challenge.verifiedToday) {
                success = true
                delay(700)
                onVerified()
            } else {
                challengeId = challenge.challengeId
                    ?: throw IllegalStateException("The server did not issue a face verification challenge. Please try again.")
                mode = challenge.mode
                steps = challenge.steps
                startedAt = System.currentTimeMillis()
                if (!cameraGranted && challenge.mode != "enroll") permissionLauncher.launch(Manifest.permission.CAMERA)
            }
        } catch (e: Exception) {
            error = e.message ?: "Unable to start identity verification."
        } finally {
            loading = false
        }
    }

    fun acceptFrame(face: Face, captureFrame: () -> CapturedIdentityFrame?) {
        if (submitting || success || stepIndex >= steps.size) return
        val now = System.currentTimeMillis()

        // Identity uses three clear, front-facing samples. Directional frames
        // prove liveness but are not averaged into the identity template.
        if (!identityReady) {
            val centered = abs(face.headEulerAngleY) <= 7f && abs(face.headEulerAngleX) <= 7f
            if (!centered) {
                centeredSince = 0L
                return
            }
            if (centeredSince == 0L) {
                centeredSince = now
                return
            }
            if (now - centeredSince < 450L || now - lastIdentitySampleAt < 260L) return

            val captured = captureFrame()
            lastIdentitySampleAt = now
            if (captured == null) {
                error = "Move to bright, even lighting, clean the front camera lens, and keep your whole face inside the circle."
                return
            }
            if (identitySamples.isNotEmpty() && cosineSimilarity(identitySamples.first(), captured.embedding) < .78) {
                identitySamples.clear()
                centeredSince = now
                error = "The face moved or the image was unclear. Hold still while AYOO scans your face again."
                return
            }
            identitySamples += captured.embedding
            error = null
            if (identitySamples.size >= 3) {
                identityEmbedding = averageEmbeddings(identitySamples, minimumCount = 3)
                identityReady = identityEmbedding != null
                poseSince = 0L
                if (!identityReady) {
                    identitySamples.clear()
                    error = "AYOO could not create a clear face scan. Please hold still and try again."
                }
            }
            return
        }

        val expected = steps[stepIndex]
        val poseOk = when (expected) {
            "left" -> face.headEulerAngleY < -18f
            "right" -> face.headEulerAngleY > 18f
            "up" -> face.headEulerAngleX > 12f
            "down" -> face.headEulerAngleX < -12f
            else -> abs(face.headEulerAngleY) < 10f && abs(face.headEulerAngleX) < 10f
        }
        if (!poseOk) {
            poseSince = 0L
            return
        }
        if (poseSince == 0L) {
            poseSince = now
            return
        }
        if (now - poseSince < 550L) return
        poseSince = 0L
        val captured = captureFrame()
        if (captured == null) {
            error = "Keep your whole face visible in bright, even lighting and try this position again."
            return
        }
        val frontalIdentity = identityEmbedding
        if (frontalIdentity == null || cosineSimilarity(frontalIdentity, captured.embedding) < .38) {
            identityReady = false
            identityEmbedding = null
            identitySamples.clear()
            poseEmbeddings.clear()
            enrollmentImages.clear()
            stepIndex = 0
            centeredSince = 0L
            error = "The face changed during the scan. The same rider must complete the entire verification."
            return
        }
        poseEmbeddings[expected] = captured.embedding
        if (mode == "enroll") {
            val enrollmentImage = captured.imageBase64
            if (enrollmentImage == null) {
                error = "Keep your face visible while AYOO captures this enrollment position."
                return
            }
            enrollmentImages[expected] = enrollmentImage
            error = null
        }
        val nextIndex = stepIndex + 1
        stepIndex = nextIndex
        if (nextIndex < steps.size) return

        val finalIdentityEmbedding = identityEmbedding ?: run {
            stepIndex = 0
            poseEmbeddings.clear()
            identitySamples.clear()
            identityReady = false
            error = "AYOO could not create a clear identity scan. Please repeat the verification."
            return
        }
        val id = challengeId ?: return
        submitting = true
        scope.launch {
            try {
                RiderApiClient.completeIdentityChallenge(
                    token = token,
                    challengeId = id,
                    steps = steps,
                    durationMs = System.currentTimeMillis() - startedAt,
                    identityEmbedding = finalIdentityEmbedding,
                    enrollmentImages = if (mode == "enroll") enrollmentImages.toMap() else emptyMap()
                )
                success = true
                delay(900)
                onVerified()
            } catch (e: Exception) {
                error = e.message ?: "Face verification failed. Please try again."
                stepIndex = 0
                poseEmbeddings.clear()
                identitySamples.clear()
                identityEmbedding = null
                identityReady = false
                centeredSince = 0L
                if (mode == "enroll") enrollmentImages.clear()
                startedAt = System.currentTimeMillis()
            } finally {
                submitting = false
            }
        }
    }

    Dialog(
        onDismissRequest = { if (!submitting) onDismiss() },
        properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)
    ) {
        val infiniteTransition = rememberInfiniteTransition(label = "identity-scan")
        val scanRotation by infiniteTransition.animateFloat(
            initialValue = 0f,
            targetValue = 360f,
            animationSpec = infiniteRepeatable(tween(1450, easing = LinearEasing), RepeatMode.Restart),
            label = "identity-scan-rotation"
        )
        BoxWithConstraints(
            Modifier.fillMaxSize()
                .background(
                    Brush.verticalGradient(
                        listOf(Color(0xFFFFF8FE), Color.White, Color(0xFFF8F5FF))
                    )
                )
                .statusBarsPadding()
                .navigationBarsPadding()
        ) {
            Box(
                Modifier.size(180.dp).offset(x = (-90).dp, y = (-80).dp)
                    .background(Color(0xFFFFC9ED).copy(alpha = .55f), CircleShape)
            )
            Box(
                Modifier.align(Alignment.TopEnd).size(155.dp).offset(x = 72.dp, y = (-54).dp)
                    .background(Color(0xFFE5CCFF).copy(alpha = .62f), CircleShape)
            )

            val viewportWidth = maxWidth
            val viewportHeight = maxHeight
            val cameraSize = minOf(viewportWidth - 54.dp, 330.dp, viewportHeight * .39f)
            val expectedStep = steps.getOrNull(stepIndex)
            val completedFraction = if (steps.isEmpty()) 0f else stepIndex.coerceAtMost(steps.size).toFloat() / steps.size
            val scanEnabled = mode != "enroll" || registrationPrepared

            Column(
                Modifier.fillMaxSize().padding(horizontal = 22.dp, vertical = 10.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(R.drawable.ayoo_identity_brand),
                    contentDescription = "AYOO Rider",
                    modifier = Modifier.size(if (viewportHeight < 680.dp) 58.dp else 76.dp).clip(RoundedCornerShape(20.dp))
                )
                Spacer(Modifier.height(5.dp))
                Text(
                    if (mode == "enroll") "Register your face" else "Driver selfie verification",
                    color = Color(0xFF20113F), fontWeight = FontWeight.Black,
                    fontSize = if (viewportWidth < 360.dp) 23.sp else 27.sp,
                    textAlign = TextAlign.Center
                )
                Text(
                    if (mode == "enroll") "One-time setup to protect your rider account."
                    else "Face check is required every time you go online.",
                    color = Color(0xFF776D99), fontSize = 14.sp, textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(12.dp))

                Box(Modifier.size(cameraSize + 30.dp), contentAlignment = Alignment.Center) {
                    Canvas(Modifier.fillMaxSize()) {
                        val stroke = 9.dp.toPx()
                        val inset = stroke / 2f
                        val arcSize = Size(size.width - stroke, size.height - stroke)
                        drawCircle(Color(0xFFE7DDF2), style = Stroke(stroke))
                        if (completedFraction > 0f) {
                            drawArc(
                                brush = Brush.sweepGradient(listOf(IdentityPink, Color(0xFF7A20FF), IdentityPink)),
                                startAngle = -90f, sweepAngle = completedFraction * 360f,
                                useCenter = false, topLeft = Offset(inset, inset), size = arcSize,
                                style = Stroke(stroke, cap = StrokeCap.Round)
                            )
                        }
                        if (scanEnabled && !loading && !success && !submitting && cameraGranted) {
                            drawArc(
                                color = Color(0xFFC72BFF), startAngle = scanRotation, sweepAngle = 64f,
                                useCenter = false, topLeft = Offset(inset, inset), size = arcSize,
                                style = Stroke(stroke, cap = StrokeCap.Round)
                            )
                        }
                    }

                    Surface(
                        modifier = Modifier.size(cameraSize),
                        shape = CircleShape,
                        color = if (success) Color.Transparent else Color(0xFF17131D),
                        shadowElevation = 8.dp
                    ) {
                        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                            if (scanEnabled && cameraGranted && !loading && !success && challengeId != null) {
                                RiderIdentityCamera(
                                    modifier = Modifier.fillMaxSize(),
                                    onFace = ::acceptFrame,
                                    onError = { error = it }
                                )
                            } else when {
                                loading -> CircularProgressIndicator(color = IdentityPink)
                                success -> {
                                    Image(
                                        painter = painterResource(R.drawable.ayoo_ride_safe_success),
                                        contentDescription = "AYOO Ride Safe",
                                        contentScale = ContentScale.Fit,
                                        modifier = Modifier.fillMaxSize().padding(10.dp)
                                    )
                                }
                                !cameraGranted -> Text("Camera access needed", color = Color.White, textAlign = TextAlign.Center)
                            }
                        }
                    }

                    if (scanEnabled && identityReady && !loading && !success && !submitting && cameraGranted) {
                        DirectionArrow(
                            step = expectedStep,
                            modifier = Modifier.align(directionAlignment(expectedStep))
                        )
                    }
                }

                Spacer(Modifier.height(12.dp))
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color(0xFFF8EEFF),
                    shape = RoundedCornerShape(22.dp)
                ) {
                    Row(
                        Modifier.fillMaxWidth().padding(horizontal = 17.dp, vertical = 15.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Surface(shape = CircleShape, color = Color(0xFFEFD8FF), modifier = Modifier.size(62.dp)) {
                            Box(contentAlignment = Alignment.Center) {
                                Text(if (identityReady) directionGlyph(expectedStep) else "◎", color = Color(0xFF7A20FF), fontSize = 39.sp, fontWeight = FontWeight.Black)
                            }
                        }
                        Spacer(Modifier.width(14.dp))
                        Column(Modifier.weight(1f)) {
                            Text(
                                when {
                                    loading -> "Preparing secure camera…"
                                    success -> "Identity verified"
                                    submitting -> "Checking your identity…"
                                    !cameraGranted -> "Front camera required"
                                    !identityReady -> "Secure face scan"
                                    else -> instructionFor(expectedStep)
                                },
                                color = if (success) IdentityGreen else Color(0xFF261348),
                                fontSize = 20.sp, fontWeight = FontWeight.Black
                            )
                            Text(
                                when {
                                    success -> "Going online…"
                                    submitting -> "Please wait while AYOO verifies your face."
                                    !identityReady -> "Face the camera and hold still. This is automatic and is not an extra liveness step."
                                    else -> "Step ${stepIndex.coerceAtMost(steps.lastIndex) + 1} of ${steps.size} • Hold until complete."
                                },
                                color = Color(0xFF776D99), fontSize = 13.sp
                            )
                            Row(Modifier.padding(top = 9.dp), horizontalArrangement = Arrangement.spacedBy(9.dp)) {
                                steps.indices.forEach { index ->
                                    Box(
                                        Modifier.size(if (index == stepIndex && !success) 11.dp else 9.dp)
                                            .background(
                                                if (index < stepIndex || success) IdentityPinkDeep
                                                else if (index == stepIndex) Color(0xFF8A27FF)
                                                else Color(0xFFDCD7E7),
                                                CircleShape
                                            )
                                    )
                                }
                            }
                        }
                    }
                }

                error?.let {
                    Text(it, color = Color(0xFFB3261E), textAlign = TextAlign.Center, fontSize = 12.sp, modifier = Modifier.padding(top = 8.dp))
                }
                Spacer(Modifier.weight(1f))
                if (!cameraGranted && !success) {
                    Button(
                        onClick = { permissionLauncher.launch(Manifest.permission.CAMERA) },
                        colors = ButtonDefaults.buttonColors(containerColor = IdentityPinkDeep),
                        modifier = Modifier.fillMaxWidth().height(52.dp),
                        shape = RoundedCornerShape(26.dp)
                    ) { Text("Allow front camera", fontWeight = FontWeight.Bold) }
                    Spacer(Modifier.height(8.dp))
                }
                if (!success && !submitting) {
                    TextButton(
                        onClick = onDismiss,
                        modifier = Modifier.fillMaxWidth().height(52.dp)
                            .background(Color(0xFFF0EEF6), RoundedCornerShape(26.dp))
                    ) { Text("Cancel", color = Color(0xFF6E6685), fontSize = 17.sp, fontWeight = FontWeight.Bold) }
                }
            }
            if (mode == "enroll" && !registrationPrepared && !loading) {
                EnrollmentPreparation(
                    onStart = {
                        registrationPrepared = true
                        if (!cameraGranted) permissionLauncher.launch(Manifest.permission.CAMERA)
                    },
                    onCancel = onDismiss
                )
            }
        }
    }
}

@Composable
private fun EnrollmentPreparation(onStart: () -> Unit, onCancel: () -> Unit) {
    Column(
        modifier = Modifier.fillMaxSize()
            .background(Brush.verticalGradient(listOf(Color(0xFFFFF8FE), Color.White, Color(0xFFF8F5FF))))
            .padding(horizontal = 24.dp, vertical = 18.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Image(
            painter = painterResource(R.drawable.ayoo_identity_brand),
            contentDescription = "AYOO Rider",
            modifier = Modifier.size(92.dp)
        )
        Text(
            "Prepare for face registration",
            color = Color(0xFF20113F),
            fontSize = 25.sp,
            fontWeight = FontWeight.Black,
            textAlign = TextAlign.Center
        )
        Text(
            "A clear first scan helps AYOO recognize only the registered rider during attendance.",
            color = Color(0xFF776D99),
            fontSize = 14.sp,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 6.dp, bottom = 16.dp)
        )
        Surface(
            modifier = Modifier.fillMaxWidth(),
            color = Color(0xFFF8EEFF),
            shape = RoundedCornerShape(22.dp)
        ) {
            Column(Modifier.padding(horizontal = 20.dp, vertical = 17.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                PreparationItem("1", "Stand in front of a plain, light-colored wall.")
                PreparationItem("2", "Use a bright place with even light on your whole face.")
                PreparationItem("3", "Clean the front-camera lens before starting.")
                PreparationItem("4", "Remove your helmet, mask, sunglasses, and anything covering your face.")
                PreparationItem("5", "Hold the phone steady at eye level and keep only one person in view.")
            }
        }
        Spacer(Modifier.weight(1f))
        Button(
            onClick = onStart,
            modifier = Modifier.fillMaxWidth().height(56.dp),
            shape = RoundedCornerShape(18.dp),
            colors = ButtonDefaults.buttonColors(containerColor = IdentityPinkDeep)
        ) { Text("I’m ready — Start secure scan", fontWeight = FontWeight.Black, fontSize = 16.sp) }
        Spacer(Modifier.height(9.dp))
        TextButton(onClick = onCancel, modifier = Modifier.fillMaxWidth().height(48.dp)) {
            Text("Cancel", color = Color(0xFF6E6685), fontWeight = FontWeight.Bold)
        }
    }
}

@Composable
private fun PreparationItem(number: String, text: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Surface(shape = CircleShape, color = Color(0xFF8A27FF), modifier = Modifier.size(30.dp)) {
            Box(contentAlignment = Alignment.Center) {
                Text(number, color = Color.White, fontWeight = FontWeight.Black, fontSize = 13.sp)
            }
        }
        Spacer(Modifier.width(12.dp))
        Text(text, color = Color(0xFF2B1B48), fontSize = 14.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
    }
}

@Composable
private fun DirectionArrow(step: String?, modifier: Modifier = Modifier) {
    Box(modifier.size(76.dp).background(Color(0xFFEFD8FF).copy(alpha = .72f), CircleShape), contentAlignment = Alignment.Center) {
        Surface(shape = CircleShape, color = Color(0xFF922CFF), modifier = Modifier.size(60.dp), shadowElevation = 8.dp) {
            Box(contentAlignment = Alignment.Center) {
                Text(directionGlyph(step), color = Color.White, fontSize = 40.sp, fontWeight = FontWeight.Black)
            }
        }
    }
}

private fun directionAlignment(step: String?): Alignment = when (step) {
    "left" -> Alignment.CenterEnd
    "right" -> Alignment.CenterStart
    "up" -> Alignment.TopCenter
    "down" -> Alignment.BottomCenter
    else -> Alignment.CenterEnd
}

private fun directionGlyph(step: String?): String = when (step) {
    "left" -> "→"
    "right" -> "←"
    "up" -> "↑"
    "down" -> "↓"
    else -> ""
}

@Composable
private fun RiderIdentityCamera(modifier: Modifier = Modifier, onFace: (Face, () -> CapturedIdentityFrame?) -> Unit, onError: (String) -> Unit) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val cameraExecutor = remember { Executors.newSingleThreadExecutor() }
    val embeddingEngine = remember { FaceEmbeddingEngine(context.applicationContext) }
    val detector = remember {
        FaceDetection.getClient(
            FaceDetectorOptions.Builder()
                .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_ACCURATE)
                .setContourMode(FaceDetectorOptions.CONTOUR_MODE_NONE)
                .setLandmarkMode(FaceDetectorOptions.LANDMARK_MODE_ALL)
                .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_ALL)
                .setMinFaceSize(.28f)
                .build()
        )
    }
    val processing = remember { AtomicBoolean(false) }
    val controller = remember {
        LifecycleCameraController(context).apply {
            cameraSelector = CameraSelector.DEFAULT_FRONT_CAMERA
            setEnabledUseCases(CameraController.IMAGE_ANALYSIS)
        }
    }
    val previewView = remember {
        PreviewView(context).apply {
            scaleType = PreviewView.ScaleType.FILL_CENTER
            implementationMode = PreviewView.ImplementationMode.COMPATIBLE
            this.controller = controller
        }
    }

    DisposableEffect(lifecycleOwner, controller) {
        try {
            controller.setImageAnalysisAnalyzer(cameraExecutor) { imageProxy ->
                analyzeIdentityFrame(imageProxy, detector, processing) { face ->
                    onFace(face) { captureIdentityFrame(imageProxy, face, embeddingEngine) }
                }
            }
            controller.bindToLifecycle(lifecycleOwner)
        } catch (e: Exception) {
            onError(e.message ?: "Unable to open the front camera.")
        }
        onDispose {
            controller.clearImageAnalysisAnalyzer()
            controller.unbind()
            detector.close()
            embeddingEngine.close()
            cameraExecutor.shutdown()
        }
    }

    AndroidView(factory = { previewView }, modifier = modifier)
}

private fun captureIdentityFrame(
    imageProxy: ImageProxy,
    face: Face,
    embeddingEngine: FaceEmbeddingEngine
): CapturedIdentityFrame? {
    if (face.boundingBox.width() < 120 || face.boundingBox.height() < 160) return null
    return try {
        val raw = imageProxy.toBitmap()
        val upright = raw.rotate(imageProxy.imageInfo.rotationDegrees.toFloat())
        if (upright !== raw) raw.recycle()
        val alignedFace = alignFaceByEyes(upright, face) ?: run {
            upright.recycle()
            return null
        }
        if (!hasUsableFaceDetail(alignedFace)) {
            alignedFace.recycle()
            upright.recycle()
            return null
        }
        val visualCrop = cropFaceWithMargin(upright, face.boundingBox)
        val embedding = embeddingEngine.embed(alignedFace).map(Float::toDouble)
        val image = visualCrop?.toEnrollmentImageBase64()
        alignedFace.recycle()
        visualCrop?.recycle()
        upright.recycle()
        CapturedIdentityFrame(embedding = embedding, imageBase64 = image)
    } catch (_: Throwable) {
        null
    }
}

/** Reject blank, gray, badly mapped, underexposed, or overexposed face crops. */
private fun hasUsableFaceDetail(bitmap: Bitmap): Boolean {
    var count = 0
    var sum = 0.0
    var sumSquares = 0.0
    var gradient = 0.0
    var gradientCount = 0
    for (y in 8 until bitmap.height - 8 step 2) {
        var previous = -1.0
        for (x in 8 until bitmap.width - 8 step 2) {
            val pixel = bitmap.getPixel(x, y)
            val luminance = (.299 * android.graphics.Color.red(pixel)) +
                (.587 * android.graphics.Color.green(pixel)) +
                (.114 * android.graphics.Color.blue(pixel))
            sum += luminance
            sumSquares += luminance * luminance
            count++
            if (previous >= 0.0) {
                gradient += abs(luminance - previous)
                gradientCount++
            }
            previous = luminance
        }
    }
    if (count == 0 || gradientCount == 0) return false
    val mean = sum / count
    val variance = max(0.0, (sumSquares / count) - (mean * mean))
    val contrast = sqrt(variance)
    val edgeDetail = gradient / gradientCount
    return mean in 38.0..222.0 && contrast >= 18.0 && edgeDetail >= 3.4
}

private fun Bitmap.rotate(degrees: Float): Bitmap {
    if (degrees == 0f) return this
    val matrix = Matrix().apply { postRotate(degrees) }
    return Bitmap.createBitmap(this, 0, 0, width, height, matrix, true)
}

private fun alignFaceByEyes(source: Bitmap, face: Face): Bitmap? {
    val leftEye = face.getLandmark(FaceLandmark.LEFT_EYE)?.position ?: return null
    val rightEye = face.getLandmark(FaceLandmark.RIGHT_EYE)?.position ?: return null
    val eyeDistance = kotlin.math.hypot(
        (rightEye.x - leftEye.x).toDouble(),
        (rightEye.y - leftEye.y).toDouble()
    )
    if (eyeDistance < 24.0) return null
    val transform = Matrix()
    val mapped = transform.setPolyToPoly(
        floatArrayOf(leftEye.x, leftEye.y, rightEye.x, rightEye.y), 0,
        floatArrayOf(34f, 42f, 78f, 42f), 0,
        2
    )
    if (!mapped) return null
    return Bitmap.createBitmap(112, 112, Bitmap.Config.ARGB_8888).also { target ->
        val canvas = android.graphics.Canvas(target)
        canvas.drawColor(android.graphics.Color.rgb(127, 127, 127))
        canvas.drawBitmap(source, transform, Paint(Paint.ANTI_ALIAS_FLAG or Paint.FILTER_BITMAP_FLAG))
    }
}

private fun cropFaceWithMargin(source: Bitmap, box: Rect): Bitmap? {
    val marginX = (box.width() * .28f).toInt()
    val marginY = (box.height() * .24f).toInt()
    val left = (box.left - marginX).coerceIn(0, source.width - 1)
    val top = (box.top - marginY).coerceIn(0, source.height - 1)
    val right = (box.right + marginX).coerceIn(left + 1, source.width)
    val bottom = (box.bottom + marginY).coerceIn(top + 1, source.height)
    if (right - left < 80 || bottom - top < 100) return null
    return Bitmap.createBitmap(source, left, top, right - left, bottom - top)
}

private fun Bitmap.toEnrollmentImageBase64(): String? = try {
    val maxSide = 720
    val largestSide = maxOf(width, height)
    val resized = if (largestSide > maxSide) {
        val scale = maxSide.toFloat() / largestSide.toFloat()
        Bitmap.createScaledBitmap(this, (width * scale).toInt(), (height * scale).toInt(), true)
    } else this
    val output = ByteArrayOutputStream()
    val encoded = if (resized.compress(Bitmap.CompressFormat.JPEG, 80, output)) {
        Base64.encodeToString(output.toByteArray(), Base64.NO_WRAP)
    } else null
    if (resized !== this) resized.recycle()
    encoded
} catch (_: Throwable) {
    null
}

@androidx.annotation.OptIn(androidx.camera.core.ExperimentalGetImage::class)
private fun analyzeIdentityFrame(
    imageProxy: ImageProxy,
    detector: com.google.mlkit.vision.face.FaceDetector,
    processing: AtomicBoolean,
    onFace: (Face) -> Unit
) {
    if (!processing.compareAndSet(false, true)) {
        imageProxy.close()
        return
    }
    val mediaImage = imageProxy.image
    if (mediaImage == null) {
        processing.set(false)
        imageProxy.close()
        return
    }
    detector.process(InputImage.fromMediaImage(mediaImage, imageProxy.imageInfo.rotationDegrees))
        .addOnSuccessListener { faces ->
            if (faces.size == 1) onFace(faces.first())
        }
        .addOnCompleteListener {
            processing.set(false)
            imageProxy.close()
        }
}

private fun averageEmbeddings(embeddings: List<List<Double>>, minimumCount: Int): List<Double>? {
    if (embeddings.size < minimumCount || embeddings.any { it.size != 192 }) return null
    val average = DoubleArray(192)
    embeddings.forEach { embedding -> embedding.forEachIndexed { index, value -> average[index] += value } }
    for (index in average.indices) average[index] /= embeddings.size.toDouble()
    val norm = sqrt(average.sumOf { it * it })
    if (!norm.isFinite() || norm < 1e-9) return null
    return average.map { it / norm }
}

private fun cosineSimilarity(left: List<Double>, right: List<Double>): Double {
    if (left.size != 192 || right.size != 192) return -1.0
    var dot = 0.0
    var leftNorm = 0.0
    var rightNorm = 0.0
    for (index in left.indices) {
        dot += left[index] * right[index]
        leftNorm += left[index] * left[index]
        rightNorm += right[index] * right[index]
    }
    if (leftNorm < 1e-9 || rightNorm < 1e-9) return -1.0
    return dot / (sqrt(leftNorm) * sqrt(rightNorm))
}

private fun instructionFor(step: String?): String = when (step) {
    "left" -> "Turn your head LEFT"
    "right" -> "Turn your head RIGHT"
    "up" -> "Look UP"
    "down" -> "Look DOWN"
    else -> "Hold your position"
}
