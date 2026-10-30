package com.jcdevstudio.ayoocustomerapp.ui

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Rect
import android.graphics.RectF
import android.graphics.Path
import android.graphics.drawable.BitmapDrawable
import android.graphics.drawable.Drawable
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.Logout
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.CameraAlt
import androidx.compose.material.icons.filled.Call
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Comment
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Image
import androidx.compose.material.icons.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material.icons.filled.Map
import androidx.compose.material.icons.filled.MenuBook
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.filled.MyLocation
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Remove
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Send
import androidx.compose.material.icons.filled.Share
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material.icons.filled.Storefront
import androidx.compose.material.icons.outlined.AccountCircle
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.ShoppingCart
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Divider
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.Switch
import androidx.compose.material3.Scaffold
import androidx.compose.material3.ModalNavigationDrawer
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.NavigationDrawerItem
import androidx.compose.material3.rememberDrawerState
import androidx.compose.material3.DrawerValue
import androidx.compose.material.icons.filled.Menu
import androidx.compose.material.icons.filled.Tune
import androidx.compose.material.icons.filled.ShoppingBag
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.zIndex
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import com.jcdevstudio.ayoocustomerapp.R
import com.jcdevstudio.ayoocustomerapp.core.config.AppEnvironment
import com.jcdevstudio.ayoocustomerapp.core.image.ImageUploadOptimizer
import com.jcdevstudio.ayoocustomerapp.core.network.AyooApiClient
import com.jcdevstudio.ayoocustomerapp.core.network.ProfilePhotoClient
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerUser
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerAddress
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerOrderDetail
import com.jcdevstudio.ayoocustomerapp.core.network.OrderTracking
import com.jcdevstudio.ayoocustomerapp.core.network.OrderMessage
import com.jcdevstudio.ayoocustomerapp.core.network.PabiliRequest
import com.jcdevstudio.ayoocustomerapp.core.network.PharmacyRequest
import com.jcdevstudio.ayoocustomerapp.core.network.RoadRoute
import com.jcdevstudio.ayoocustomerapp.core.network.SocialPost
import com.jcdevstudio.ayoocustomerapp.core.network.SocialComment
import com.jcdevstudio.ayoocustomerapp.core.network.SocialMedia
import com.jcdevstudio.ayoocustomerapp.core.network.SocialLikeResult
import com.jcdevstudio.ayoocustomerapp.core.network.HomeCategory
import com.jcdevstudio.ayoocustomerapp.core.network.HomeDeal
import com.jcdevstudio.ayoocustomerapp.core.network.GeoPoint as ApiGeoPoint
import com.jcdevstudio.ayoocustomerapp.data.session.SessionManager
import com.jcdevstudio.ayoocustomerapp.core.network.GoogleEnrollment
import com.jcdevstudio.ayoocustomerapp.data.DemoData
import com.jcdevstudio.ayoocustomerapp.model.CartLine
import com.jcdevstudio.ayoocustomerapp.model.OrderSummary
import com.jcdevstudio.ayoocustomerapp.model.Product
import com.jcdevstudio.ayoocustomerapp.model.Store
import com.jcdevstudio.ayoocustomerapp.model.StoreType
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlin.math.ceil
import kotlin.math.cos
import kotlin.math.roundToInt
import kotlin.math.sin
import kotlin.math.sqrt
import kotlin.math.atan2
import java.text.NumberFormat
import java.io.ByteArrayOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.util.Locale
import org.osmdroid.config.Configuration
import org.osmdroid.events.MapEventsReceiver
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.BoundingBox
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.MapEventsOverlay
import org.osmdroid.views.overlay.Marker
import org.osmdroid.views.overlay.Polyline

private val AyooPink = Color(0xFFFF00B7)
private val AyooPinkDark = Color(0xFFE600A4)
private val SoftGray = Color(0xFFF5F4F7)
private val MidGray = Color(0xFF77737D)
private val Ink = Color(0xFF28242C)
private val GoodGreen = Color(0xFF2EAD63)

internal sealed interface Screen {
    data object Splash : Screen
    data object Login : Screen
    data object Register : Screen
    data object Home : Screen
    data object Search : Screen
    data object ForYou : Screen
    data object Cart : Screen
    data object MyFind : Screen
    data object Wallet : Screen
    data object Account : Screen
    data object Pabili : Screen
    data object Pharmacy : Screen
    data object Nearby : Screen
    data object Orders : Screen
    data object VendorDirectory : Screen
    data object LimitedDeals : Screen
    data object Addresses : Screen
    data object Favorites : Screen
    data object EditProfile : Screen
    data class OrderDetail(val orderNo: String) : Screen
    data class TrackOrder(val orderNo: String) : Screen
    data class TrackPabili(val id: Long) : Screen
    data class TrackPharmacy(val id: Long) : Screen
    data class StoreDetail(val storeId: String) : Screen
}

internal class AyooState(context: Context) {
    private suspend fun prepareCustomerPayment(method: String) {
        if(method == "cod") AyooApiClient.customerGps = resolveCustomerGps(appContext)
            ?: throw IllegalStateException("Enable GPS and check your location for COD, or choose online payment.")
    }
    var screen by mutableStateOf<Screen>(Screen.Splash)
    private val history = mutableListOf<Screen>()
    val cart = mutableStateListOf<CartLine>()
    val orders = mutableStateListOf<OrderSummary>()
    val addresses = mutableStateListOf<CustomerAddress>()
    val favoriteStoreIds = mutableStateListOf<String>()
    val favoriteProductIds = mutableStateListOf<String>()
    val recentSearches = mutableStateListOf<String>()
    private val appContext = context.applicationContext
    private val homeContentPrefs = appContext.getSharedPreferences("ayoo_home_content_cache", Context.MODE_PRIVATE)
    val stores = mutableStateListOf<Store>()
    val homeCategories = mutableStateListOf<HomeCategory>().apply {
        addAll(listOf(
            HomeCategory("food","Food","🍽️",homeContentPrefs.getString("category_food", null)),
            HomeCategory("mart","Mart","🛒",homeContentPrefs.getString("category_mart", null)),
            HomeCategory("pharmacy","Pharmacy","💊",homeContentPrefs.getString("category_pharmacy", null)),
            HomeCategory("pabili","Pabili","📦",homeContentPrefs.getString("category_pabili", null))
        ))
    }
    val limitedDeals = mutableStateListOf<HomeDeal>()
    var homeBannerImageUrl by mutableStateOf<String?>(homeContentPrefs.getString("banner", null))
    private val session = SessionManager(appContext)
    val walletAuthToken: String? get() = session.token

    var googleError by mutableStateOf<String?>(null)
    var googleEnrollment by mutableStateOf<GoogleEnrollment?>(runCatching {
        val data=org.json.JSONObject(RegistrationDraft(appContext).read("google_enrollment",""))
        GoogleEnrollment(data.getString("proof"),data.optString("first"),data.optString("last"),data.getString("email"))
    }.getOrNull())
    var currentUser by mutableStateOf<CustomerUser?>(session.user())
    var selectedDeliveryAddress by mutableStateOf<CustomerAddress?>(null)
    var defaultAddress by mutableStateOf("")
    var defaultLatitude by mutableStateOf<Double?>(null)
    var defaultLongitude by mutableStateOf<Double?>(null)
    var homeLoading by mutableStateOf(false)
    var homeError by mutableStateOf<String?>(null)
    var homeLoadedOnce by mutableStateOf(false)
    var customerDataLoading by mutableStateOf(false)
    var customerDataError by mutableStateOf<String?>(null)
    var orderSubmitting by mutableStateOf(false)

    val isLoggedIn: Boolean get() = session.isLoggedIn

    fun navigate(target: Screen, rememberCurrent: Boolean = true) {
        if (rememberCurrent && screen !is Screen.Splash && screen !is Screen.Login && screen !is Screen.Register) {
            history.add(screen)
        }
        screen = target
    }

    fun back() {
        screen = if (history.isNotEmpty()) history.removeAt(history.lastIndex) else Screen.Home
    }

    fun store(id: String): Store = stores.firstOrNull { it.id == id } ?: Store(id,"Store unavailable",StoreType.FOOD,"","",0.0,"🛍️",emptyList(),emptyList(),isOpen=false)

    fun cartCount(): Int = cart.sumOf { it.quantity }
    fun subtotal(): Double = cart.sumOf { it.product.price * it.quantity }

    fun add(product: Product) {
        if (!product.isAvailable) return
        if (cart.isNotEmpty() && cart.first().product.storeId != product.storeId) {
            cart.clear()
        }
        val idx = cart.indexOfFirst { it.product.id == product.id }
        if (idx >= 0) cart[idx] = cart[idx].copy(quantity = cart[idx].quantity + 1)
        else cart.add(CartLine(product, 1))
    }

    fun decrement(product: Product) {
        val idx = cart.indexOfFirst { it.product.id == product.id }
        if (idx < 0) return
        val line = cart[idx]
        if (line.quantity <= 1) cart.removeAt(idx) else cart[idx] = line.copy(quantity = line.quantity - 1)
    }

    suspend fun refreshHome(force: Boolean = false) {
        if (homeLoading || (homeLoadedOnce && !force)) return
        homeLoading = true
        homeError = null
        try {
            val payload = AyooApiClient.loadHome()
            stores.clear()
            stores.addAll(payload.stores)
            if (payload.categories.isNotEmpty()) {
                homeCategories.clear()
                homeCategories.addAll(payload.categories)
            }
            limitedDeals.clear()
            limitedDeals.addAll(payload.limitedDeals)
            homeBannerImageUrl = payload.bannerImageUrl
            val cacheEdit = homeContentPrefs.edit()
            if (payload.bannerImageUrl.isNullOrBlank()) cacheEdit.remove("banner") else cacheEdit.putString("banner", payload.bannerImageUrl)
            payload.categories.forEach { category ->
                val key = "category_${category.key.lowercase()}"
                if (category.iconUrl.isNullOrBlank()) cacheEdit.remove(key) else cacheEdit.putString(key, category.iconUrl)
            }
            cacheEdit.apply()
            homeLoadedOnce = true
        } catch (e: Exception) {
            homeError = e.message ?: "Could not connect to AYOO server."
        } finally {
            homeLoading = false
        }
    }


    suspend fun refreshCustomerData() {
        val token = session.token ?: return
        if (customerDataLoading) return
        customerDataLoading = true
        customerDataError = null
        try {
            val profile = AyooApiClient.loadProfile(token)
            currentUser = profile.user
            session.saveUser(profile.user)
            if(selectedDeliveryAddress==null){
                defaultAddress=profile.defaultAddress?:"";defaultLatitude=profile.defaultLatitude;defaultLongitude=profile.defaultLongitude
            }
            val remoteOrders = AyooApiClient.loadOrders(token)
            orders.clear()
            orders.addAll(remoteOrders)
            val extra = AyooApiClient.loadCustomerStage2(token)
            currentUser = extra.user
            session.saveUser(extra.user)
            addresses.clear(); addresses.addAll(extra.addresses)
            favoriteStoreIds.clear(); favoriteStoreIds.addAll(extra.favoriteStoreIds)
            favoriteProductIds.clear(); favoriteProductIds.addAll(extra.favoriteProductIds)
            recentSearches.clear(); recentSearches.addAll(extra.recentSearches)
            selectedDeliveryAddress?.takeIf{it.id>0}?.let{chosen->selectedDeliveryAddress=extra.addresses.firstOrNull{it.id==chosen.id}}
            (selectedDeliveryAddress?:extra.addresses.firstOrNull { it.isDefault })?.let { a ->
                defaultAddress = a.addressText
                defaultLatitude = a.latitude
                defaultLongitude = a.longitude
            }
        } catch (e: Exception) {
            customerDataError = e.message ?: "Could not load your AYOO account."
        } finally {
            customerDataLoading = false
        }
    }

    suspend fun loadTracking(orderNo: String): Result<OrderTracking> {
        val token = session.token
            ?: return Result.failure(IllegalStateException("Please log in to track your order."))
        return try {
            Result.success(AyooApiClient.loadOrderTracking(token, orderNo))
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun loadOrderMessages(orderNo: String): Result<List<OrderMessage>> {
        val token = session.token
            ?: return Result.failure(IllegalStateException("Please log in to open messages."))
        return try {
            Result.success(AyooApiClient.loadOrderMessages(token, orderNo))
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun sendOrderMessage(orderNo: String, message: String): Result<List<OrderMessage>> {
        val token = session.token
            ?: return Result.failure(IllegalStateException("Please log in to send a message."))
        return try {
            Result.success(AyooApiClient.sendOrderMessage(token, orderNo, message))
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun sendOrderImageMessage(orderNo: String, webpBytes: ByteArray, caption: String = ""): Result<List<OrderMessage>> {
        val token = session.token
            ?: return Result.failure(IllegalStateException("Please log in to send an image."))
        return try {
            Result.success(AyooApiClient.sendOrderImageMessage(token, orderNo, webpBytes, caption))
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun loadRoadRoute(stops: List<ApiGeoPoint>): Result<RoadRoute> {
        return try {
            Result.success(AyooApiClient.loadRoadRoute(stops))
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun submitOrder(
        deliveryAddress: String,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        paymentMethod: String,
        notes: String,
        promoCode: String = "",
        tipAmount: Double = 0.0
    ): Result<OrderSummary> {
        val token = session.token
            ?: return Result.failure(IllegalStateException("Please log in before placing an order."))
        if (cart.isEmpty()) return Result.failure(IllegalStateException("Your cart is empty."))
        if (deliveryAddress.isBlank()) return Result.failure(IllegalArgumentException("Delivery address is required."))

        orderSubmitting = true
        return try {
            prepareCustomerPayment(paymentMethod)
            val order = AyooApiClient.createOrder(
                token = token,
                cart = cart.toList(),
                deliveryAddress = deliveryAddress,
                deliveryLatitude = deliveryLatitude,
                deliveryLongitude = deliveryLongitude,
                paymentMethod = paymentMethod,
                notes = notes,
                promoCode = promoCode,
                tipAmount = tipAmount
            )
            orders.removeAll { it.id == order.id }
            orders.add(0, order)
            // Checkout uses a snapshot of the selected saved address.
            // Do not silently overwrite the customer's default Account address.
            cart.clear()
            Result.success(order)
        } catch (e: Exception) {
            Result.failure(e)
        } finally {
            orderSubmitting = false
        }
    }

    fun isStoreFavorite(storeId: String): Boolean = favoriteStoreIds.contains(storeId)
    fun isProductFavorite(productId: String): Boolean = favoriteProductIds.contains(productId)

    suspend fun toggleStoreFavorite(storeId: String): String? {
        val token = session.token ?: return "Please log in to follow stores."
        return try {
            val favorite = AyooApiClient.toggleFavorite(token, "store", storeId)
            favoriteStoreIds.remove(storeId); if (favorite) favoriteStoreIds.add(storeId)
            null
        } catch (e: Exception) { e.message ?: "Unable to update favorite." }
    }

    suspend fun toggleProductFavorite(productId: String): String? {
        val token = session.token ?: return "Please log in to save favorites."
        return try {
            val favorite = AyooApiClient.toggleFavorite(token, "product", productId)
            favoriteProductIds.remove(productId); if (favorite) favoriteProductIds.add(productId)
            null
        } catch (e: Exception) { e.message ?: "Unable to update favorite." }
    }

    suspend fun removeSearch(query: String) {
        recentSearches.remove(query)
        session.token?.let { runCatching { AyooApiClient.removeRecentSearch(it,query) } }
    }

    suspend fun saveSearch(query: String) {
        val q = query.trim(); if (q.isBlank()) return
        recentSearches.remove(q); recentSearches.add(0, q)
        while (recentSearches.size > 12) recentSearches.removeAt(recentSearches.lastIndex)
        val token = session.token ?: return
        try { AyooApiClient.saveRecentSearch(token, q) } catch (_: Exception) { }
    }

    suspend fun saveAddress(address: CustomerAddress): String? {
        val token = session.token ?: return "Please log in first."
        return try {
            AyooApiClient.saveAddress(token, address)
            refreshCustomerData()
            null
        } catch (e: Exception) { e.message ?: "Unable to save address." }
    }

    suspend fun checkCustomerServiceArea(latitude: Double, longitude: Double) =
        runCatching { AyooApiClient.checkServiceArea(latitude, longitude) }

    suspend fun loadActiveCustomerServiceCities() =
        runCatching { AyooApiClient.loadServiceCities() }

    suspend fun deleteAddress(id: Long): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.deleteAddress(token, id); refreshCustomerData(); null } catch (e: Exception) { e.message ?: "Unable to delete address." }
    }

    suspend fun updateProfile(name: String, email: String, phone: String): String? {
        val token = session.token ?: return "Please log in first."
        return try {
            currentUser = AyooApiClient.updateCustomerProfile(token, name.trim(), email.trim(), phone.trim())
            currentUser?.let(session::saveUser)
            refreshCustomerData(); null
        } catch (e: Exception) { e.message ?: "Unable to update profile." }
    }

    suspend fun uploadProfilePhoto(bytes: ByteArray, mimeType: String): String? {
        val token = session.token ?: return "Please log in first."
        return try {
            val path = ProfilePhotoClient.upload(token, bytes, mimeType)
            currentUser = currentUser?.copy(profilePhoto = path)
            currentUser?.let(session::saveUser)
            refreshCustomerData()
            null
        } catch (e: Exception) { e.message ?: "Unable to upload profile photo." }
    }

    suspend fun loadOrderDetail(orderNo: String): Result<CustomerOrderDetail> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try { Result.success(AyooApiClient.loadOrderDetail(token, orderNo)) } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun cancelOrder(orderNo: String, reason: String): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.cancelOrder(token, orderNo, reason); refreshHome(force = true); refreshCustomerData(); null } catch (e: Exception) { e.message ?: "Unable to cancel order." }
    }

    suspend fun editOrder(orderNo: String, items: List<Pair<String, Int>>, tipAmount: Double): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.editOrder(token, orderNo, items, tipAmount); refreshHome(force = true); refreshCustomerData(); null } catch (e: Exception) { e.message ?: "Unable to edit order." }
    }

    suspend fun reviewOrder(orderNo: String, rating: Int, comment: String): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.submitOrderReview(token, orderNo, rating, comment); refreshHome(force = true); null } catch (e: Exception) { e.message ?: "Unable to submit review." }
    }

    suspend fun reportOrderIssue(orderNo: String, category: String, message: String): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.submitOrderIssue(token, orderNo, category, message); null } catch (e: Exception) { e.message ?: "Unable to submit issue." }
    }

    suspend fun reorder(orderNo: String): Result<Int> {
        val detail = loadOrderDetail(orderNo).getOrElse { return Result.failure(it) }
        refreshHome(force = true)
        cart.clear()
        var added = 0
        detail.items.forEach { item ->
            val product = item.productId?.let { id -> stores.asSequence().flatMap { it.products.asSequence() }.firstOrNull { it.id == id && it.isAvailable } }
            if (product != null) { repeat(item.quantity.coerceAtLeast(1)) { add(product) }; added += item.quantity.coerceAtLeast(1) }
        }
        return if (added > 0) Result.success(added) else Result.failure(IllegalStateException("These items are currently unavailable."))
    }

    suspend fun loadPricingQuote(
        service: String,
        subtotal: Double,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        vendorId: Long? = null,
        pickupLatitude: Double? = null,
        pickupLongitude: Double? = null,
        promoCode: String = ""
    ): Result<com.jcdevstudio.ayoocustomerapp.core.network.PricingQuote> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try {
            Result.success(AyooApiClient.loadPricingQuote(token, service, subtotal, deliveryLatitude, deliveryLongitude, vendorId, pickupLatitude, pickupLongitude, promoCode))
        } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun createPabili(
        buyFrom: String, itemList: String, pickupLatitude: Double, pickupLongitude: Double,
        deliveryAddress: String, deliveryLatitude: Double, deliveryLongitude: Double,
        estimatedBudget: Double, paymentMethod: String, notes: String, referenceImageBase64: String?, promoCode: String = ""
    ): Result<PabiliRequest> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try {
            prepareCustomerPayment(paymentMethod)
            Result.success(AyooApiClient.createPabili(token, buyFrom, itemList, pickupLatitude, pickupLongitude, deliveryAddress, deliveryLatitude, deliveryLongitude, estimatedBudget, paymentMethod, notes, referenceImageBase64, promoCode))
        } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun loadPabiliRequests(): Result<List<PabiliRequest>> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try { Result.success(AyooApiClient.loadPabiliRequests(token)) } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun loadPabiliTracking(id: Long): Result<PabiliRequest> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try { Result.success(AyooApiClient.loadPabiliTracking(token, id)) } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun cancelPabili(id: Long): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.cancelPabili(token, id); null } catch (e: Exception) { e.message ?: "Unable to cancel Pabili request." }
    }

    suspend fun createPharmacyRequest(
        vendorId: Long,
        requestedItems: String,
        prescriptionImageBase64: String,
        deliveryAddress: String,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        paymentMethod: String,
        notes: String,
        promoCode: String = ""
    ): Result<PharmacyRequest> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try {
            prepareCustomerPayment(paymentMethod)
            Result.success(AyooApiClient.createPharmacyRequest(token, vendorId, requestedItems, prescriptionImageBase64, deliveryAddress, deliveryLatitude, deliveryLongitude, paymentMethod, notes, promoCode))
        } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun loadPharmacyRequests(): Result<List<PharmacyRequest>> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try { Result.success(AyooApiClient.loadPharmacyRequests(token)) } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun loadPharmacyTracking(id: Long): Result<PharmacyRequest> {
        val token = session.token ?: return Result.failure(IllegalStateException("Please log in first."))
        return try { Result.success(AyooApiClient.loadPharmacyTracking(token, id)) } catch (e: Exception) { Result.failure(e) }
    }

    suspend fun acceptPharmacyQuote(id: Long): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.acceptPharmacyQuote(token, id); null } catch (e: Exception) { e.message ?: "Unable to accept final amount." }
    }

    suspend fun respondPharmacyClarification(id: Long, message: String): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.respondPharmacyClarification(token, id, message); null } catch (e: Exception) { e.message ?: "Unable to send reply." }
    }

    suspend fun cancelPharmacyRequest(id: Long): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.cancelPharmacyRequest(token, id); null } catch (e: Exception) { e.message ?: "Unable to cancel prescription request." }
    }

    private fun acceptCustomerSession(result: com.jcdevstudio.ayoocustomerapp.core.network.AuthResult) {
        if(currentUser!=null&&currentUser?.id!=result.user.id){selectedDeliveryAddress=null;defaultAddress="";defaultLatitude=null;defaultLongitude=null;cart.clear()}
        addresses.clear();orders.clear();favoriteStoreIds.clear();favoriteProductIds.clear();recentSearches.clear()
        session.save(result);currentUser=result.user;googleEnrollment=null;RegistrationDraft(appContext).write("google_enrollment","")
    }

    suspend fun completeGoogle(code: String,verifier: String): String? {
        return try {
            val result=AyooApiClient.exchangeGoogle(code,verifier)
            if(result.enrollment!=null){googleEnrollment=result.enrollment;RegistrationDraft(appContext).write("google_enrollment",org.json.JSONObject().put("proof",result.enrollment.proof).put("first",result.enrollment.firstName).put("last",result.enrollment.lastName).put("email",result.enrollment.email).toString());navigate(Screen.Register,false)}
            else {val auth=result.auth ?: throw IllegalStateException("Invalid Google response.");acceptCustomerSession(auth);homeLoadedOnce=false;refreshHome(true);refreshCustomerData();navigate(Screen.Home,false)}
            null
        }catch(e:Exception){e.message ?: "Google sign-in failed."}
    }

    suspend fun completeGoogleIdToken(idToken: String): String? {
        return try {
            val result=AyooApiClient.loginWithGoogle(idToken)
            acceptCustomerSession(result);homeLoadedOnce=false;refreshHome(true);refreshCustomerData();navigate(Screen.Home,false)
            null
        } catch(e:Exception) { e.message ?: "Google sign-in failed." }
    }

    suspend fun login(identifier: String, password: String): String? {
        return try {
            val result = AyooApiClient.login(identifier.trim(), password)
            acceptCustomerSession(result)
            homeLoadedOnce = false
            refreshHome(force = true)
            refreshCustomerData()
            navigate(Screen.Home, rememberCurrent = false)
            null
        } catch (e: Exception) {
            e.message ?: "Login failed."
        }
    }

    suspend fun register(
        name: String,
        email: String,
        phone: String,
        password: String,
        address: String,
        latitude: Double,
        longitude: Double,
        birthDate: String,
        idFrontWebp: ByteArray,
        idBackWebp: ByteArray
    ): String? {
        return try {
            val result = AyooApiClient.register(name.trim(), email.trim(), phone.trim(), password, address.trim(), latitude, longitude, birthDate, idFrontWebp, idBackWebp, googleEnrollment?.proof)
            acceptCustomerSession(result)
            googleEnrollment=null

            homeLoadedOnce = false
            refreshHome(force = true)
            refreshCustomerData()
            navigate(Screen.Home, rememberCurrent = false)
            null
        } catch (e: Exception) {
            e.message ?: "Registration failed."
        }
    }

    suspend fun socialFeed(following: Boolean = false, offset: Int = 0): Result<List<SocialPost>> = runCatching { AyooApiClient.loadSocialFeed(session.token, following, offset) }
    suspend fun vendorSocialPosts(vendorId: Long): Result<List<SocialPost>> = runCatching { AyooApiClient.loadVendorSocialPosts(session.token, vendorId) }
    suspend fun socialMedia(postId: Long): Result<SocialMedia> = runCatching { AyooApiClient.loadSocialMedia(session.token, postId) }
    suspend fun socialLike(postId: Long): Result<SocialLikeResult> { val token=session.token ?: return Result.failure(IllegalStateException("Please log in to like posts.")); return runCatching { AyooApiClient.toggleSocialLike(token, postId) } }
    suspend fun socialFollow(vendorId: Long): Result<Boolean> { val token=session.token ?: return Result.failure(IllegalStateException("Please log in to follow stores.")); return runCatching { val following=AyooApiClient.toggleSocialFollow(token,vendorId);if(following){if(!favoriteStoreIds.contains(vendorId.toString()))favoriteStoreIds.add(vendorId.toString())}else favoriteStoreIds.remove(vendorId.toString());following } }
    suspend fun socialComments(postId: Long): Result<List<SocialComment>> = runCatching { AyooApiClient.loadSocialComments(postId) }
    suspend fun socialComment(postId: Long, comment: String): Result<Unit> { val token=session.token ?: return Result.failure(IllegalStateException("Please log in to comment.")); return runCatching { AyooApiClient.addSocialComment(token,postId,comment) } }
    suspend fun socialShare(postId: Long): Result<Unit> = runCatching { AyooApiClient.recordSocialShare(postId) }
    suspend fun socialView(postId: Long): Result<Unit> = runCatching { AyooApiClient.recordSocialView(postId) }
    suspend fun socialReportPost(postId: Long, reason: String): Result<Unit> { val token=session.token ?: return Result.failure(IllegalStateException("Please log in to report content.")); return runCatching { AyooApiClient.reportSocialPost(token,postId,reason) } }
    suspend fun socialReportComment(commentId: Long, reason: String): Result<Unit> { val token=session.token ?: return Result.failure(IllegalStateException("Please log in to report content.")); return runCatching { AyooApiClient.reportSocialComment(token,commentId,reason) } }

    suspend fun logout() {
        val token = session.token
        if (!token.isNullOrBlank()) {
            try { AyooApiClient.clearLiveLocation(token) } catch (_: Exception) { }
            try { AyooApiClient.logout(token) } catch (_: Exception) { }
        }
        session.clear()
        currentUser = null
        googleEnrollment=null;RegistrationDraft(appContext).write("google_enrollment","")
        addresses.clear();orders.clear();favoriteStoreIds.clear();favoriteProductIds.clear();recentSearches.clear()
        selectedDeliveryAddress=null;defaultAddress="";defaultLatitude=null;defaultLongitude=null
        cart.clear()
        history.clear()
        navigate(Screen.Login, rememberCurrent = false)
    }
}

@Composable
fun AyooCustomerApp() {
    val context = LocalContext.current
    val state = remember { AyooState(context) }
    val liveLocationUserId=state.currentUser?.id
    val lifecycleOwner=LocalLifecycleOwner.current
    val liveLocationScope=rememberCoroutineScope()
    var appVisible by remember { mutableStateOf(lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.STARTED)) }
    DisposableEffect(lifecycleOwner,liveLocationUserId) {
        val observer=LifecycleEventObserver { _,event ->
            when(event){
                Lifecycle.Event.ON_START -> appVisible=true
                Lifecycle.Event.ON_STOP -> {
                    appVisible=false
                    state.walletAuthToken?.let { token -> liveLocationScope.launch { runCatching { AyooApiClient.clearLiveLocation(token) } } }
                }
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }
    LaunchedEffect(liveLocationUserId,appVisible) {
        while(liveLocationUserId!=null && state.isLoggedIn && appVisible) {
            val token=state.walletAuthToken
            if(!token.isNullOrBlank()) {
                runCatching { resolveCustomerGps(context) }.getOrNull()?.let { gps ->
                    AyooApiClient.customerGps=gps
                    runCatching { AyooApiClient.updateLiveLocation(token,gps) }
                }
            }
            delay(60_000)
        }
    }
    LaunchedEffect(GoogleSignInFlow.walletReturned) {if(GoogleSignInFlow.walletReturned){GoogleSignInFlow.walletReturned=false;state.navigate(if(state.isLoggedIn)Screen.Wallet else Screen.Login,false)}}
    val googleUri=GoogleSignInFlow.returnedUri
    LaunchedEffect(googleUri) {
        if(googleUri!=null){GoogleSignInFlow.returnedUri=null;val draft=RegistrationDraft(context);val verifier=draft.read("google_oauth_verifier","")
            val reported=googleUri.getQueryParameter("error")
            if(reported!=null){state.googleError=reported;state.navigate(Screen.Login,false)}
            else {val code=googleUri.getQueryParameter("code")?:"";if(verifier.isBlank()){state.googleError="Start Google sign-in again.";state.navigate(Screen.Login,false)}else{state.googleError=state.completeGoogle(code,verifier);if(state.googleError!=null)state.navigate(Screen.Login,false)}}
            draft.write("google_oauth_verifier","")
        }
    }
    BackHandler(enabled=state.screen!=Screen.Home && state.screen!=Screen.Login && state.screen!=Screen.Splash){state.back()}
    val currentScreen = state.screen

    // Give every route its own fresh composition group. This avoids reusing SlotTable
    // groups when switching between the main Scaffold and the WebView tracking route.
    androidx.compose.runtime.key(currentScreen) {
        when (currentScreen) {
            Screen.Splash -> SplashScreen {
                state.navigate(if (state.isLoggedIn) Screen.Home else Screen.Login, rememberCurrent = false)
            }
            Screen.Login -> LoginScreen(state)
            Screen.Register -> RegisterScreen(state)
            Screen.Home -> MainShell(state) { HomeScreen(state) }
            Screen.Search -> MainShell(state) { SearchScreen(state) }
            Screen.ForYou -> MainShell(state) { ForYouScreen(state) }
            Screen.Cart -> MainShell(state) { CartScreen(state) }
            Screen.MyFind -> MainShell(state) { MyFindScreen(state) }
            Screen.Wallet -> DetailShell(state,"AYOO Pay") { CustomerWalletScreen(state) }
            Screen.Account -> MainShell(state) { AccountScreen(state) }
            Screen.Pabili -> DetailShell(state, "Pabili") { PabiliStage3Screen(state) }
            Screen.Pharmacy -> DetailShell(state, "Pharmacy") { PharmacyStage4Screen(state) }
            Screen.Nearby -> DetailShell(state, "Nearby stores") { NearbyScreen(state) }
            Screen.Orders -> DetailShell(state, "My orders") { OrdersScreen(state) }
            Screen.VendorDirectory -> DetailShell(state, "All vendors") { VendorDirectoryScreen(state) }
            Screen.LimitedDeals -> DetailShell(state, "Limited deals") { LimitedDealsScreen(state) }
            Screen.Addresses -> DetailShell(state, "Saved addresses") { CustomerAddressesScreen(state) }
            Screen.Favorites -> DetailShell(state, "Favorites") { CustomerFavoritesScreen(state) }
            Screen.EditProfile -> DetailShell(state, "Personal info") { CustomerEditProfileScreen(state) }
            is Screen.OrderDetail -> DetailShell(state, "Order details") { CustomerOrderDetailScreen(state, currentScreen.orderNo) }
            is Screen.TrackOrder -> TrackingRouteScreen(state, currentScreen.orderNo)
            is Screen.TrackPabili -> PabiliTrackingRouteScreen(state, currentScreen.id)
            is Screen.TrackPharmacy -> PharmacyTrackingRouteScreen(state, currentScreen.id)
            is Screen.StoreDetail -> {
                val store = state.store(currentScreen.storeId)
                DetailShell(state, store.name) { StoreScreen(state, store) }
            }
        }
    }
}

@Composable
private fun LoginScreen(state: AyooState) {
    var identifier by remember {mutableStateOf("")}
    var password by remember {mutableStateOf("")}
    var visible by remember {mutableStateOf(false)}
    var error by remember {mutableStateOf<String?>(null)}
    var busy by remember {mutableStateOf(false)}
    val scope=rememberCoroutineScope()
    Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(AyooPink,Color(0xFF8723CA))))) {
        BoxWithConstraints(Modifier.fillMaxSize().safeDrawingPadding().imePadding().padding(horizontal=16.dp,vertical=8.dp),contentAlignment=Alignment.BottomCenter) {
            val compact=maxHeight<650.dp
            val keyboard=maxHeight<480.dp
            Column(Modifier.widthIn(max=460.dp).fillMaxSize(),horizontalAlignment=Alignment.CenterHorizontally) {
                if(!keyboard) Image(painterResource(R.drawable.ayoo_login_mascot),"AYOO delivery dog",Modifier.weight(1f).fillMaxWidth(),contentScale=ContentScale.Fit,alignment=Alignment.BottomCenter)
                Card(Modifier.fillMaxWidth(),shape=RoundedCornerShape(24.dp),colors=CardDefaults.cardColors(containerColor=Color(0xFFFFE6FA)),elevation=CardDefaults.cardElevation(6.dp)) {
                    Column(Modifier.padding(horizontal=20.dp,vertical=if(keyboard)8.dp else 16.dp),verticalArrangement=Arrangement.spacedBy(if(compact)6.dp else 12.dp),horizontalAlignment=Alignment.CenterHorizontally) {
                        if(!keyboard) {
                            Text("Sign up or log in",fontSize=22.sp,fontWeight=FontWeight.Bold,color=Ink,modifier=Modifier.fillMaxWidth())
                            Text("Your everyday, made easier.",fontSize=12.sp,color=MidGray,modifier=Modifier.fillMaxWidth())
                            GoogleContinueButton(state)
                            Text("or",fontSize=12.sp,color=MidGray)
                        }
                        OutlinedTextField(identifier,{identifier=it;error=null;state.googleError=null},label={Text("Email or mobile number")},modifier=Modifier.fillMaxWidth(),singleLine=true,shape=RoundedCornerShape(12.dp),keyboardOptions=KeyboardOptions(imeAction=ImeAction.Next))
                        OutlinedTextField(password,{password=it;error=null;state.googleError=null},label={Text("Password")},modifier=Modifier.fillMaxWidth(),singleLine=true,visualTransformation=if(visible)androidx.compose.ui.text.input.VisualTransformation.None else PasswordVisualTransformation(),trailingIcon={IconButton(onClick={visible=!visible}){Icon(if(visible)Icons.Filled.VisibilityOff else Icons.Filled.Visibility,if(visible)"Hide password" else "Show password")}},shape=RoundedCornerShape(12.dp),keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Password,imeAction=ImeAction.Done))
                        Button(enabled=!busy,onClick={busy=true;scope.launch{error=state.login(identifier,password);busy=false}},modifier=Modifier.fillMaxWidth().height(48.dp),colors=ButtonDefaults.buttonColors(containerColor=AyooPink),shape=RoundedCornerShape(12.dp)){Text(if(busy)"Logging in…" else "Log in")}
                        (error?:state.googleError)?.takeIf{it.isNotBlank()}?.let{Text(it,color=Color(0xFFB3261E),fontSize=11.sp,maxLines=2)}
                        if(!keyboard) {
                            TextButton(onClick={state.navigate(Screen.Register,false)}){Text("New to AYOO? Create an account",color=AyooPink)}
                            TextButton(onClick={state.navigate(Screen.Home,false)}){Text("Explore shops first",color=Color(0xFF8723CA))}
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun RegisterScreen(state: AyooState) {
    val draft = rememberRegistrationDraft()
    var firstName by rememberDraftState(draft, "firstName", draft.read("name", "").substringBefore(" "))
    var lastName by rememberDraftState(draft, "lastName", draft.read("name", "").substringAfter(" ", ""))
    val name=(firstName.trim()+" "+lastName.trim()).trim()
    var email by rememberDraftState(draft, "email", "")
    LaunchedEffect(state.googleEnrollment?.proof) {state.googleEnrollment?.let{if(draft.read("google_prefilled_proof","")!=it.proof){firstName=it.firstName;lastName=it.lastName;email=it.email;draft.write("google_prefilled_proof",it.proof)}}}
    var phone by rememberDraftState(draft, "phone", "+63")
    var signupStep by rememberDraftState(draft,"signupStep",0)
    BackHandler{if(signupStep>0)signupStep=0 else state.navigate(Screen.Login,false)}
    var birthDate by rememberDraftState(draft, "birthDate", "")
    var idFrontWebp by rememberDraftState<ByteArray?>(draft, "idFrontWebp", null)
    var idBackWebp by rememberDraftState<ByteArray?>(draft, "idBackWebp", null)
    var address by rememberDraftState(draft, "address", "")
    var password by rememberDraftState(draft, "password", "")
    var latitude by rememberDraftState<Double?>(draft, "latitude", null)
    var longitude by rememberDraftState<Double?>(draft, "longitude", null)
    var serviceCity by rememberDraftState<String?>(draft, "serviceCity", null)
    var mapCenterLat by remember { mutableStateOf<Double?>(14.5995) }
    var mapCenterLng by remember { mutableStateOf<Double?>(120.9842) }
    var showMap by remember { mutableStateOf(false) }
    var checkingPin by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var loading by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    fun loadId(uri: Uri, onReady: (ByteArray) -> Unit) {
        scope.launch {
            runCatching {
                val raw = context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: error("Unable to read ID image.")
                ImageUploadOptimizer.toWebp(raw, maxSide = 1800, quality = 82)
            }.onSuccess { onReady(it); error = null }.onFailure { error = it.message ?: "Unable to prepare ID image." }
        }
    }
    val idFrontPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri -> if (uri != null) loadId(uri) { idFrontWebp = it } }
    val idBackPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri -> if (uri != null) loadId(uri) { idBackWebp = it } }

    if (showMap) {
        val startLat = latitude ?: mapCenterLat
        val startLng = longitude ?: mapCenterLng
        if (startLat != null && startLng != null) {
            DeliveryPinPickerDialog(
                initialAddress = address,
                initialLatitude = latitude,
                initialLongitude = longitude,
                onDismiss = { showMap = false },
                onConfirm = { lat, lng, selectedAddress ->
                    address = selectedAddress
                    showMap = false
                    latitude = lat
                    longitude = lng
                    serviceCity = "Map pin selected"
                    error = null

                }
            )
        }
    }

    LazyColumn(
        Modifier.fillMaxSize().background(Color.White).safeDrawingPadding(),
        contentPadding = PaddingValues(24.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        item {
            Text("Create AYOO account", fontWeight = FontWeight.Bold, fontSize = 27.sp)
            Text("Registration is open across the Philippines.", color = MidGray)
            Spacer(Modifier.height(4.dp))
        }
        if(signupStep==0) {
            item { GoogleContinueButton(state);state.googleError?.let{Text(it,color=Color(0xFFB3261E))} }
            item { Row(horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(firstName,{firstName=it;error=null},label={Text("First name")},singleLine=true,modifier=Modifier.weight(1f))
                OutlinedTextField(lastName,{lastName=it;error=null},label={Text("Last name")},singleLine=true,modifier=Modifier.weight(1f))
            } }
            item { OutlinedTextField(phone.removePrefix("+63").removePrefix("0").removePrefix("63"),{val digits=it.filter(Char::isDigit);val national=if(digits.startsWith("63")&&digits.length>10)digits.drop(2) else if(digits.startsWith("0")&&digits.length>10)digits.drop(1) else digits;phone="+63"+national.take(10);error=null},prefix={Text("+63 ")},label={Text("Phone")},keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Phone),singleLine=true,modifier=Modifier.fillMaxWidth()) }
            item { OutlinedTextField(email,{email=it;error=null},readOnly=state.googleEnrollment!=null,label={Text("Email")},keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Email),singleLine=true,modifier=Modifier.fillMaxWidth()) }
            item { SyncedAddressField(address,latitude,longitude) { value,lat,lng -> address=value;latitude=lat;longitude=lng;error=null } }
            if(state.googleEnrollment==null) item {
                OutlinedTextField(password,{password=it;error=null},label={Text("Password")},singleLine=true,visualTransformation=PasswordVisualTransformation(),modifier=Modifier.fillMaxWidth())
                val strength=listOf(password.length>=8,password.any{it.isUpperCase()},password.any{it.isDigit()},password.any{!it.isLetterOrDigit()}).count{it}
                if(password.isNotEmpty()){LinearProgressIndicator(progress=strength/4f,modifier=Modifier.fillMaxWidth().padding(top=8.dp),color=if(strength>=3)GoodGreen else AyooPink);Text(if(strength==4)"Strong password" else if(strength>=2)"Medium password" else "Weak password",fontSize=11.sp,color=MidGray)}
            }
        } else {
            item { Text("Verification",fontWeight=FontWeight.Bold,fontSize=20.sp);Text("Age 18+ · Both sides of one valid ID",fontSize=12.sp,color=MidGray) }
            item { OutlinedTextField(birthDate,{birthDate=it.take(10);error=null},label={Text("Birth date (YYYY-MM-DD)")},singleLine=true,modifier=Modifier.fillMaxWidth()) }
            item { Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                OutlinedButton(onClick={idFrontPicker.launch("image/*")},modifier=Modifier.weight(1f)){Text(if(idFrontWebp==null)"Upload ID front" else "✓ ID front")}
                OutlinedButton(onClick={idBackPicker.launch("image/*")},modifier=Modifier.weight(1f)){Text(if(idBackWebp==null)"Upload ID back" else "✓ ID back")}
            } }
            item { TextButton(onClick={signupStep=0;error=null}){Text("← Edit my details")} }
        }
        if (error != null) item { Text(error!!, color = Color(0xFFB3261E), fontSize = 13.sp) }
        item {
            Button(
                onClick = {
                    when {
                        firstName.isBlank() || lastName.isBlank() -> error = "Enter your first and last name."
                        !android.util.Patterns.EMAIL_ADDRESS.matcher(email.trim()).matches() -> error = "Enter a valid email."
                        !phone.matches(Regex("\\+639[0-9]{9}")) -> error = "Enter your 10-digit mobile number after +63."
                        signupStep==1 && !birthDate.matches(Regex("\\d{4}-\\d{2}-\\d{2}")) -> error = "Enter birth date as YYYY-MM-DD."
                        signupStep==1 && (idFrontWebp == null || idBackWebp == null) -> error = "Upload the front and back of one valid ID."
                        latitude == null || longitude == null -> error = "Confirm your address or choose a suggestion on the map."
                        address.isBlank() -> error = "Enter your delivery address."
                        state.googleEnrollment==null && password.length < 8 -> error = "Password must be at least 8 characters."
                        signupStep==0 -> {signupStep=1;error=null}
                        else -> {
                            loading = true
                            scope.launch {
                                error = state.register(name, email, phone, password, address, latitude!!, longitude!!, birthDate, idFrontWebp!!, idBackWebp!!)
                                if(error == null) draft.clear()
                                loading = false
                            }
                        }
                    }
                },
                enabled = !loading && !checkingPin,
                modifier = Modifier.fillMaxWidth().height(50.dp),
                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
            ) {
                if (loading) CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.dp, color = Color.White)
                else Text(if(signupStep==0)"Next · Verification" else "Create account", fontWeight = FontWeight.Bold)
            }
        }
        item {
            TextButton(onClick = { state.navigate(Screen.Login, rememberCurrent = false) }, modifier = Modifier.fillMaxWidth()) {
                Text("Already have an account? Log in", color = AyooPink)
            }
        }
    }
}

@Composable
private fun SplashScreen(onDone: () -> Unit) {
    LaunchedEffect(Unit) { delay(1700); onDone() }
    Box(Modifier.fillMaxSize().background(AyooPink)) {
        Image(
            painter = painterResource(R.drawable.ayoo_splash_reference),
            contentDescription = "AYOO",
            modifier = Modifier.fillMaxSize(),
            contentScale = ContentScale.Fit
        )
    }
}

private val LocalCustomerMenu=compositionLocalOf<()->Unit>{{}}

@Composable
private fun MainShell(state: AyooState, content: @Composable () -> Unit) {
    val drawer=rememberDrawerState(DrawerValue.Closed)
    val scope=rememberCoroutineScope()
    var chooseAddress by remember { mutableStateOf(false) }
    if(chooseAddress) SyncedAddressDialog(state.defaultAddress,state.defaultLatitude,state.defaultLongitude,{chooseAddress=false}) { lat,lng,value ->
        state.selectedDeliveryAddress=CustomerAddress(-1,"Selected location",value,lat,lng,false);state.defaultAddress=value;state.defaultLatitude=lat;state.defaultLongitude=lng;chooseAddress=false
    }
    ModalNavigationDrawer(drawerState=drawer,drawerContent={
        ModalDrawerSheet(modifier=Modifier.widthIn(max=320.dp),drawerContainerColor=Color.White) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(16.dp)) {
                Row(Modifier.fillMaxWidth().padding(vertical=20.dp),verticalAlignment=Alignment.CenterVertically) {
                    AyooProfilePhoto(state.currentUser?.profilePhoto,52.dp);Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) { Text(state.currentUser?.name?:"Welcome to AYOO",fontWeight=FontWeight.Bold,fontSize=18.sp,maxLines=2,overflow=TextOverflow.Ellipsis);Text(if(state.isLoggedIn)"Your everyday, made easier." else "Log in for your next order.",fontSize=11.sp,color=MidGray) }
                }
                val routes=listOf(Triple("Home",Screen.Home,Icons.Filled.Home),Triple("For you",Screen.ForYou,Icons.Filled.Favorite),Triple("Search",Screen.Search,Icons.Filled.Search),Triple("AYOO Pay",Screen.Wallet,Icons.Filled.AccountBalanceWallet),Triple("My account",Screen.Account,Icons.Filled.Person))
                routes.forEach { (label,target,icon) -> NavigationDrawerItem(label={Text(label)},icon={Icon(icon,null,tint=AyooPink)},selected=state.screen==target,onClick={scope.launch{drawer.close()};state.navigate(if(target==Screen.Wallet&&!state.isLoggedIn)Screen.Login else target,rememberCurrent=false)},modifier=Modifier.padding(vertical=2.dp)) }
                TextButton(onClick={scope.launch{drawer.close();if(state.isLoggedIn)state.logout() else state.navigate(Screen.Login,false)}}){Icon(Icons.Filled.Logout,null);Spacer(Modifier.width(12.dp));Text(if(state.isLoggedIn)"Log out" else "Log in / Sign up")}

            }
        }
    }) {
        CompositionLocalProvider(LocalCustomerMenu provides {scope.launch{drawer.open()};Unit}) {
        Scaffold(containerColor=Color.White,topBar={
            if(state.screen!=Screen.Search)
            Surface(color=AyooPink) {
                Row(Modifier.fillMaxWidth().statusBarsPadding().height(64.dp).padding(horizontal=12.dp),verticalAlignment=Alignment.CenterVertically) {
                    IconButton(onClick={scope.launch{drawer.open()}}){Icon(Icons.Filled.Menu,"Open side menu",tint=Color.White)}
                    val headerTitle=when(state.screen){Screen.Home->"Home";Screen.ForYou->"For you";Screen.Account->"My Account";Screen.Wallet->"AYOO Pay";Screen.Cart->"Cart";else->"AYOO"}
                    Text(headerTitle,color=Color.White,fontSize=22.sp,fontWeight=FontWeight.Bold,modifier=Modifier.weight(1f).padding(start=8.dp))
                    IconButton(onClick={state.navigate(Screen.Cart)}) {
                        androidx.compose.material3.BadgedBox(badge={if(state.cartCount()>0)androidx.compose.material3.Badge(containerColor=Color.White,contentColor=AyooPink){Text(state.cartCount().toString())}}){Icon(Icons.Filled.ShoppingBag,"Open cart",tint=Color.White,modifier=Modifier.size(25.dp))}
                    }
                }
            }
        }) { padding -> Box(Modifier.fillMaxSize().padding(padding)){content()} }
        }
    }
}

@Composable
private fun DetailShell(state: AyooState, title: String, content: @Composable () -> Unit) {
    Scaffold(
        containerColor = Color.White,
        topBar = {
            Surface(shadowElevation = 1.dp, color = Color.White) {
                Row(
                    Modifier.fillMaxWidth().statusBarsPadding().height(56.dp).padding(horizontal = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    IconButton(onClick = state::back) { Icon(Icons.Filled.ArrowBack, contentDescription = "Back") }
                    Text(title, fontWeight = FontWeight.Bold, fontSize = 18.sp, maxLines = 1, overflow = TextOverflow.Ellipsis,modifier=Modifier.weight(1f))
                    IconButton(onClick={state.navigate(Screen.Cart)}){Icon(Icons.Filled.ShoppingBag,"Open cart")}
                }
            }
        }
    ) { innerPadding ->
        Box(Modifier.fillMaxSize().padding(innerPadding)) { content() }
    }
}

@Composable
private fun HomeScreen(state: AyooState) {
    val columns=if(LocalConfiguration.current.screenWidthDp>=600)3 else 2
    CustomerLocationWelcome()
    val homeScope=rememberCoroutineScope()
    LaunchedEffect(Unit) {
        state.refreshHome(force = true)
        if (state.isLoggedIn) state.refreshCustomerData()
    }
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(bottom = 24.dp)
    ) {
        item { SearchEntry { state.navigate(Screen.Search) } }
        item { SectionTitle("Shop categories") }
        item { CategoryRow(state) }
        item {
            Row(
                Modifier.fillMaxWidth().padding(top = 10.dp),
                horizontalArrangement = Arrangement.Center
            ) {
                Text("Home", color = AyooPink, fontWeight = FontWeight.Bold, modifier = Modifier.clickable { })
                Spacer(Modifier.width(28.dp))
                Text("For you", color = Ink, fontWeight = FontWeight.SemiBold, modifier = Modifier.clickable { state.navigate(Screen.ForYou) })
            }
            Box(Modifier.fillMaxWidth().padding(top = 8.dp), contentAlignment = Alignment.Center) {
                Box(Modifier.width(58.dp).height(2.dp).background(AyooPink))
            }
        }
        item {
            val bannerModifier = Modifier.fillMaxWidth().padding(20.dp, 14.dp, 20.dp, 8.dp).height(145.dp).clip(RoundedCornerShape(14.dp))
            if (!state.homeBannerImageUrl.isNullOrBlank()) {
                AyooRemoteImage(state.homeBannerImageUrl, "AYOO", bannerModifier, ContentScale.Crop)
            } else {
                Image(painterResource(R.drawable.ayoo_home_banner), contentDescription = "AYOO promo", modifier = bannerModifier, contentScale = ContentScale.Crop)
            }
        }
        item { SectionTitle("Limited deals", if (state.limitedDeals.isNotEmpty()) "See All" else null) { state.navigate(Screen.LimitedDeals) } }
        item {
            if (state.limitedDeals.isEmpty()) {
                Text("No active vendor promo deals right now.", color = MidGray, fontSize = 12.sp, modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp))
            } else LazyRow(contentPadding = PaddingValues(horizontal = 20.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                items(state.limitedDeals, key = { it.productId }) { deal ->
                    Card(onClick = { state.navigate(Screen.StoreDetail(deal.vendorId)) }, modifier = Modifier.width(138.dp), shape = RoundedCornerShape(12.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) {
                        AyooRemoteImage(deal.imageUrl, "🏷️", Modifier.fillMaxWidth().aspectRatio(1f), ContentScale.Crop)
                        Column(Modifier.padding(9.dp)) {
                            Text(deal.productName, fontWeight = FontWeight.Bold, fontSize = 12.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Text("₱${String.format("%.2f", deal.promoPrice)}", color = AyooPink, fontWeight = FontWeight.Black, fontSize = 13.sp)
                            Text("₱${String.format("%.2f", deal.regularPrice)}", color = MidGray, fontSize = 10.sp, textDecoration = TextDecoration.LineThrough)
                        }
                    }
                }
            }
        }
        if(state.homeError!=null) item {Text("Could not refresh shops. Check your connection and try again.",color=MidGray,fontSize=12.sp,modifier=Modifier.padding(16.dp));TextButton(onClick={homeScope.launch{state.refreshHome(true)}}){Text("Retry")} }
        item { SectionTitle("Recommended products", "See All") { state.navigate(Screen.Search) } }
        if(state.homeLoading) item { Box(Modifier.fillMaxWidth().padding(24.dp),contentAlignment=Alignment.Center){CircularProgressIndicator(color=AyooPink)} }
        state.stores.filter { it.isOpen }.flatMap { store -> store.products.filter{it.isAvailable}.map{store to it} }.take(12).chunked(columns).forEach { products ->
            item { Row(Modifier.fillMaxWidth().padding(horizontal=16.dp,vertical=6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                products.forEach { (store,product) -> GalleryProductCard(store,product,state,Modifier.weight(1f)) }
                repeat(columns-products.size){Spacer(Modifier.weight(1f))}
            } }
        }
        item { SectionTitle("Explore shops", "See All") { state.navigate(Screen.VendorDirectory) } }
        state.stores.take(6).chunked(columns).forEach { stores -> item { Row(Modifier.fillMaxWidth().padding(horizontal=16.dp,vertical=6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)){stores.forEach{GalleryStoreCard(it,state,Modifier.weight(1f))};repeat(columns-stores.size){Spacer(Modifier.weight(1f))}} } }


    }
}

@Composable
private fun HomeHeader(state: AyooState) {
    Box(
        Modifier.fillMaxWidth().background(AyooPink).statusBarsPadding().padding(20.dp, 12.dp, 20.dp, 18.dp)
    ) {
        Column {
            Text("Deliver to", color = Color.White, fontSize = 12.sp)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Filled.LocationOn, null, tint = Color.White, modifier = Modifier.size(16.dp))
                Text(state.defaultAddress, color = Color.White, fontWeight = FontWeight.SemiBold, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        Box(
            modifier = Modifier
                .align(Alignment.CenterEnd)
                .size(40.dp)
                .clickable { state.navigate(Screen.Account) },
            contentAlignment = Alignment.Center
        ) {
            AyooProfilePhoto(state.currentUser?.profilePhoto, 40.dp)
        }
    }
}

@Composable
private fun SearchEntry(onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().padding(16.dp, 14.dp, 16.dp, 6.dp).height(48.dp).clip(RoundedCornerShape(14.dp)).background(SoftGray).clickable(onClick = onClick).padding(horizontal = 14.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(Icons.Filled.Search, null, tint = AyooPink)
        Spacer(Modifier.width(10.dp))
        Text("what are you looking for?", color = MidGray, modifier = Modifier.weight(1f))
        Icon(Icons.Filled.MoreVert, null, tint = MidGray)
    }
}

@Composable
private fun CategoryRow(state: AyooState) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp), horizontalArrangement = Arrangement.SpaceBetween) {
        state.homeCategories.take(4).forEach { category ->
            val target: Screen = when (category.key.lowercase()) {
                "mart" -> Screen.MyFind
                "pharmacy" -> Screen.Pharmacy
                "pabili" -> Screen.Pabili
                else -> Screen.Search
            }
            Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(78.dp).clickable { state.navigate(target) }) {
                Surface(shape = RoundedCornerShape(14.dp), color = Color.White, shadowElevation = 2.dp, modifier = Modifier.size(72.dp)) {
                    AyooRemoteImage(category.iconUrl, category.fallback, Modifier.fillMaxSize().padding(8.dp), ContentScale.Fit)
                }
                Spacer(Modifier.height(6.dp))
                Text(category.label, fontWeight = FontWeight.Medium, fontSize = 13.sp)
            }
        }
    }
}

@Composable
private fun SectionTitle(title: String, action: String? = null, onAction: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(20.dp, 14.dp, 20.dp, 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(title, fontSize = 21.sp, fontWeight = FontWeight.Bold, color = Ink, modifier = Modifier.weight(1f))
        if (action != null) {
            Text(
                action,
                color = AyooPink,
                fontSize = 12.sp,
                fontWeight = FontWeight.SemiBold,
                modifier = if (onAction != null) Modifier.clickable(onClick = onAction).padding(6.dp) else Modifier
            )
        }
    }
}

@Composable
private fun StoreCard(store: Store, onClick: () -> Unit) {
    Card(
        onClick = onClick,
        modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 6.dp),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(2.dp)
    ) {
        if(!store.posterUrl.isNullOrBlank()) AyooRemoteImage(store.posterUrl,store.emoji,Modifier.fillMaxWidth().aspectRatio(16f/9f),ContentScale.Crop)
        else Box(Modifier.fillMaxWidth().aspectRatio(16f/9f),contentAlignment=Alignment.Center) { AyooRemoteImage(store.logoUrl?:store.imageUrl,store.emoji,Modifier.size(72.dp),ContentScale.Fit) }
        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
            AyooRemoteImage(
                imageUrl = store.logoUrl ?: store.imageUrl,
                fallback = store.emoji,
                modifier = Modifier.width(92.dp).height(72.dp).clip(RoundedCornerShape(8.dp))
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(store.name, fontWeight = FontWeight.Bold, fontSize = 16.sp)
                Text(store.subtitle, color = MidGray, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(5.dp))
                Text("★ ${store.rating}  •  ${store.deliveryMinutes} delivery", color = MidGray, fontSize = 12.sp)
                Text(if (store.isOpen) "OPEN" else "CLOSED", color = if (store.isOpen) GoodGreen else Color(0xFFB3261E), fontSize = 10.sp, fontWeight = FontWeight.Bold)
            }
            Icon(Icons.Filled.KeyboardArrowRight, null, tint = MidGray)
        }
    }
}

@Composable
private fun VendorDirectoryScreen(state: AyooState) {
    var category by remember { mutableStateOf("All") }
    var sort by remember { mutableStateOf("Recommended") }
    val visible = state.stores
        .filter { store ->
            when (category) {
                "Food" -> store.type == StoreType.FOOD
                "Mart" -> store.type == StoreType.MART
                "Pharmacy" -> store.type == StoreType.PHARMACY
                else -> true
            }
        }
        .let { stores ->
            when (sort) {
                "Rating" -> stores.sortedByDescending { it.rating }
                "Name" -> stores.sortedBy { it.name.lowercase(Locale.getDefault()) }
                else -> stores.sortedWith(compareByDescending<Store> { it.isOpen }.thenByDescending { it.rating })
            }
        }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(bottom = 28.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp)
    ) {
        item {
            LazyRow(
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 10.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(listOf("All", "Food", "Mart", "Pharmacy")) { item ->
                    FilterChip(
                        selected = category == item,
                        onClick = { category = item },
                        label = { Text(item) }
                    )
                }
            }
        }
        item {
            LazyRow(
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(listOf("Recommended", "Rating", "Name")) { item ->
                    FilterChip(
                        selected = sort == item,
                        onClick = { sort = item },
                        label = { Text(item) }
                    )
                }
            }
        }
        item {
            Text(
                "${visible.size} vendor${if (visible.size == 1) "" else "s"}",
                color = MidGray,
                fontSize = 12.sp,
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 6.dp)
            )
        }
        if (visible.isEmpty()) {
            item { Text("No vendors found in this category.", color = MidGray, modifier = Modifier.padding(20.dp)) }
        } else {
            items(visible, key = { it.id }) { store ->
                StoreCard(store) { state.navigate(Screen.StoreDetail(store.id)) }
            }
        }
    }
}

@Composable
private fun LimitedDealsScreen(state: AyooState) {
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(horizontal = 16.dp, vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        if (state.limitedDeals.isEmpty()) {
            item {
                Text(
                    "No active Limited Deals right now. Food vendors can mark promo products as Limited Deals.",
                    color = MidGray,
                    modifier = Modifier.padding(8.dp)
                )
            }
        } else {
            items(state.limitedDeals, key = { it.productId }) { deal ->
                Card(
                    onClick = { state.navigate(Screen.StoreDetail(deal.vendorId)) },
                    shape = RoundedCornerShape(14.dp),
                    colors = CardDefaults.cardColors(containerColor = Color.White)
                ) {
                    Row(Modifier.fillMaxWidth().padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
                        AyooRemoteImage(deal.imageUrl, "🏷️", Modifier.size(92.dp).clip(RoundedCornerShape(10.dp)), ContentScale.Crop)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(deal.productName, fontWeight = FontWeight.Bold)
                            Text(deal.vendorName, color = MidGray, fontSize = 12.sp)
                            Spacer(Modifier.height(5.dp))
                            Text("₱${String.format("%.2f", deal.promoPrice)}", color = AyooPink, fontWeight = FontWeight.Black)
                            Text("₱${String.format("%.2f", deal.regularPrice)}", color = MidGray, fontSize = 11.sp, textDecoration = TextDecoration.LineThrough)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun SearchScreen(state: AyooState) {
    val openMenu=LocalCustomerMenu.current
    val columns=if(LocalConfiguration.current.screenWidthDp>=600)3 else 2
    var query by remember { mutableStateOf("") }
    var filter by remember { mutableStateOf("All") }
    var openOnly by remember { mutableStateOf(false) }
    var kind by remember { mutableStateOf("Shops") }
    var showFilters by remember { mutableStateOf(false) }
    val scope=rememberCoroutineScope()
    val q=query.trim()
    LaunchedEffect(Unit){state.refreshHome(force=true);if(state.isLoggedIn)state.refreshCustomerData()}
    val stores=state.stores.filter { store -> (filter=="All"||store.type.name.equals(filter,true))&&(!openOnly||store.isOpen) }
    val storeResults=stores.filter { q.isBlank()||(it.name+" "+it.subtitle+" "+it.products.joinToString(" "){p->p.name+" "+p.category}).contains(q,true) }
    val products=stores.flatMap { store -> store.products.filter{q.isBlank()||(it.name+" "+it.description+" "+it.category+" "+store.name).contains(q,true)}.map{store to it} }
    if(showFilters) AlertDialog(onDismissRequest={showFilters=false},title={Text("Find your favorites")},text={Column{
        listOf("All","Food","Mart","Pharmacy").forEach{type->FilterChip(selected=filter==type,onClick={filter=type},label={Text(type)})}
        Row(verticalAlignment=Alignment.CenterVertically){Switch(checked=openOnly,onCheckedChange={openOnly=it});Text("Open stores only")}
    }},confirmButton={TextButton(onClick={showFilters=false}){Text("Show results")}})
    Column(Modifier.fillMaxSize()) {
        Row(Modifier.fillMaxWidth().padding(16.dp,12.dp).height(48.dp).clip(RoundedCornerShape(14.dp)).background(SoftGray).padding(start=12.dp),verticalAlignment=Alignment.CenterVertically) {
            IconButton(onClick=openMenu,modifier=Modifier.size(34.dp)){Icon(Icons.Filled.Menu,"Open side menu",tint=AyooPink)};Spacer(Modifier.width(8.dp))
            BasicTextField(query,{query=it},singleLine=true,modifier=Modifier.weight(1f),textStyle=MaterialTheme.typography.bodyLarge.copy(color=Ink),keyboardOptions=KeyboardOptions(imeAction=ImeAction.Search),keyboardActions=KeyboardActions(onSearch={scope.launch{state.saveSearch(q)}}),decorationBox={inner->Box{if(query.isEmpty())Text("Search products or shops",color=MidGray);inner()}})
            if(query.isNotEmpty())IconButton(onClick={query=""}){Icon(Icons.Filled.Close,"Clear search")}
            IconButton(onClick={showFilters=true}){Icon(Icons.Filled.Tune,"Search filters",tint=MidGray)}
        }
        Row(Modifier.fillMaxWidth().padding(horizontal=16.dp),horizontalArrangement=Arrangement.spacedBy(10.dp)) {
            listOf("Products","Shops").forEach{value->FilterChip(selected=kind==value,onClick={kind=value},label={Text(value)})}
            if(filter!="All")Text(filter,fontSize=12.sp,color=MidGray,modifier=Modifier.padding(12.dp))
        }
        LazyColumn(Modifier.fillMaxSize(),contentPadding=PaddingValues(bottom=20.dp)) {
            if(q.isBlank()&&state.recentSearches.isNotEmpty()) {
                item { Text("Recent searches",fontWeight=FontWeight.Bold,modifier=Modifier.padding(16.dp)) }
                items(state.recentSearches.take(5),key={"recent-"+it}) { term -> Row(Modifier.fillMaxWidth().padding(horizontal=16.dp),verticalAlignment=Alignment.CenterVertically) {
                    Text(term,modifier=Modifier.weight(1f).clickable{query=term}.padding(vertical=12.dp),color=MidGray)
                    IconButton(onClick={scope.launch{state.removeSearch(term)}}){Icon(Icons.Filled.Close,"Remove "+term,tint=MidGray)}
                } }
            }
            item {Text(if(q.isBlank())"Explore AYOO" else "${if(kind=="Products")products.size else storeResults.size} results",fontWeight=FontWeight.Bold,modifier=Modifier.padding(16.dp,12.dp))}
            if(kind=="Products") products.chunked(columns).forEach{row-> item {Row(Modifier.fillMaxWidth().padding(16.dp,6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)){row.forEach{(store,product)->GalleryProductCard(store,product,state,Modifier.weight(1f))};repeat(columns-row.size){Spacer(Modifier.weight(1f))}}}}
            else storeResults.chunked(columns).forEach{row->item {Row(Modifier.fillMaxWidth().padding(16.dp,6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)){row.forEach{GalleryStoreCard(it,state,Modifier.weight(1f))};repeat(columns-row.size){Spacer(Modifier.weight(1f))}}}}
            if((kind=="Products"&&products.isEmpty())||(kind=="Shops"&&storeResults.isEmpty()))item{EmptyState("No results found","Try another product, shop or category.")}
        }
    }
}

@Composable
private fun StoreScreen(state: AyooState, store: Store) {
    var tab by remember { mutableIntStateOf(1) }
    var category by remember(store.id) { mutableStateOf("All") }
    var menuSearch by remember(store.id) { mutableStateOf("") }
    var favoriteError by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp)) {
        if(!store.bannerUrl.isNullOrBlank()) item { AyooRemoteImage(store.bannerUrl,store.emoji,Modifier.fillMaxWidth().padding(20.dp,16.dp,20.dp,0.dp).aspectRatio(3f).clip(RoundedCornerShape(16.dp)),ContentScale.Fit) }
        item {
            Row(Modifier.fillMaxWidth().padding(20.dp), verticalAlignment = Alignment.CenterVertically) {
                AyooRemoteImage(
                    imageUrl = store.logoUrl ?: store.imageUrl,
                    fallback = store.emoji,
                    modifier = Modifier.size(72.dp).clip(CircleShape)
                )
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(store.name, fontWeight = FontWeight.Bold, fontSize = 20.sp)
                    Text(if (store.isOpen) "Open • ${store.deliveryMinutes}" else "Closed", color = if (store.isOpen) GoodGreen else Color(0xFFB3261E), fontSize = 12.sp)
                    if (store.openingTime != null || store.closingTime != null) Text("Hours ${store.openingTime ?: "--"} - ${store.closingTime ?: "--"}", color = MidGray, fontSize = 11.sp)
                    if (store.minimumOrder > 0) Text("Minimum order ${money(store.minimumOrder)}", color = MidGray, fontSize = 11.sp)
                }
                Icon(Icons.Filled.Storefront, null, tint = Ink)
            }
            Column(Modifier.fillMaxWidth().padding(horizontal=20.dp),verticalArrangement=Arrangement.spacedBy(6.dp)) {
                if(store.address.isNotBlank()) Text(store.address,fontSize=12.sp,color=MidGray)
                val lat=state.defaultLatitude;val lng=state.defaultLongitude
                if(lat!=null && lng!=null && store.latitude!=null && store.longitude!=null) {
                    val distance=FloatArray(1)
                    android.location.Location.distanceBetween(lat,lng,store.latitude,store.longitude,distance)
                    Text(String.format(java.util.Locale.US,"%.1f km from your delivery location",distance[0]/1000f),fontSize=12.sp,color=AyooPink)
                } else Text("Set your delivery location to see distance.",fontSize=11.sp,color=MidGray)
            }
            Button(
                onClick = { scope.launch { favoriteError = state.toggleStoreFavorite(store.id) } },
                modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).height(42.dp),
                colors = ButtonDefaults.buttonColors(containerColor = if (state.isStoreFavorite(store.id)) Color(0xFF6D1CC2) else AyooPink),
                shape = RoundedCornerShape(8.dp)
            ) { Text(if (state.isStoreFavorite(store.id)) "Following" else "Follow", fontWeight = FontWeight.Bold) }
            if (favoriteError != null) Text(favoriteError!!, color = Color(0xFFB3261E), fontSize = 11.sp, modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp))
            Row(Modifier.fillMaxWidth().padding(20.dp, 10.dp, 20.dp, 0.dp).clip(RoundedCornerShape(10.dp)).background(SoftGray)) {
                StoreTab("▦  Post", tab == 0, Modifier.weight(1f)) { tab = 0 }
                StoreTab("▤  Menu", tab == 1, Modifier.weight(1f)) { tab = 1 }
            }
        }
        if (tab == 0) {
            item {
                val vendorId = store.id.toLongOrNull()
                if (vendorId != null) {
                    VendorSocialPostGrid(state = state, vendorId = vendorId)
                } else {
                    Text(
                        "Unable to load vendor posts.",
                        color = MidGray,
                        modifier = Modifier.fillMaxWidth().padding(24.dp),
                        textAlign = TextAlign.Center
                    )
                }
            }
        } else {
            item { OutlinedTextField(menuSearch,{menuSearch=it},label={Text("Search this store’s products")},singleLine=true,modifier=Modifier.fillMaxWidth().padding(20.dp,14.dp,20.dp,0.dp)) }
            item {
                LazyRow(contentPadding = PaddingValues(horizontal = 20.dp, vertical = 12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    items((listOf("All") + (if(store.products.any { it.isPopular })listOf("__popular__") else emptyList()) + store.categories).distinct()) { cat ->
                        Surface(
                            modifier = Modifier.clickable { category = cat },
                            shape = RoundedCornerShape(18.dp),
                            color = if (category == cat) Color(0xFFFFE6F8) else Color.White,
                            border = androidx.compose.foundation.BorderStroke(1.dp, if (category == cat) AyooPink else Color(0xFFE2DFE5))
                        ) { Text(if(cat=="__popular__")"Popular" else cat, modifier = Modifier.padding(horizontal = 14.dp, vertical = 7.dp), color = if (category == cat) AyooPink else Ink, fontSize = 12.sp) }
                    }
                }
            }
            val menuProducts=store.products.filter { (category=="All"||category=="__popular__"&&it.isPopular||it.category==category) && (menuSearch.isBlank()||(it.name+" "+it.description+" "+it.category).contains(menuSearch,ignoreCase=true)) }
            val popularProducts=menuProducts.filter { it.isPopular }
            if((category=="All"||category=="__popular__")&&popularProducts.isNotEmpty()) {
                item { Column(Modifier.padding(horizontal=20.dp,vertical=8.dp)) { Text("🔥 Popular",fontWeight=FontWeight.Bold,fontSize=20.sp);Text("Favorites from this store",fontSize=12.sp,color=MidGray) } }
                items(popularProducts.chunked(2)) { row ->
                    Row(Modifier.fillMaxWidth().padding(horizontal=20.dp,vertical=6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                        row.forEach { product -> PopularMenuProductCard(store,product,state,Modifier.weight(1f)) }
                        if(row.size==1)Spacer(Modifier.weight(1f))
                    }
                }
            }
            if(category!="__popular__")for((label,rows) in menuProducts.groupBy { it.category.ifBlank { "Menu" } }) {
                item { Text(label,fontWeight=FontWeight.Bold,fontSize=20.sp,modifier=Modifier.padding(horizontal=20.dp,vertical=12.dp)) }
                items(rows) { product ->
                ProductRow(product, favorite = state.isProductFavorite(product.id), onFavorite = { scope.launch { favoriteError = state.toggleProductFavorite(product.id) } }, onAdd = { if(store.isOpen && product.isAvailable)state.add(product) }, canOrder = store.isOpen)
                }
            }
            item {
                if (state.cartCount() > 0) {
                    Button(
                        onClick = { state.navigate(Screen.Cart) },
                        modifier = Modifier.fillMaxWidth().padding(20.dp).height(50.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                        shape = RoundedCornerShape(14.dp)
                    ) { Text("View Cart (${state.cartCount()})  •  ${money(state.subtotal())}", fontWeight = FontWeight.Bold) }
                }
            }
        }
    }
}

@Composable
private fun StoreTab(label: String, selected: Boolean, modifier: Modifier, onClick: () -> Unit) {
    Box(modifier.padding(5.dp).clip(RoundedCornerShape(8.dp)).background(if(selected)Color.White else SoftGray).clickable(onClick = onClick).padding(vertical = 10.dp), contentAlignment = Alignment.Center) {
        Text(label, color = if (selected) AyooPink else Ink, fontWeight = FontWeight.SemiBold)
    }
}

@Composable
private fun ProductRow(product: Product, favorite: Boolean, onFavorite: () -> Unit, onAdd: () -> Unit, canOrder: Boolean) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 7.dp).clip(RoundedCornerShape(14.dp)).background(Color.White).border(1.dp, Color(0xFFEAE7EC), RoundedCornerShape(14.dp)).padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(product.name, fontWeight = FontWeight.Bold, fontSize = 14.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if(product.description.isNotBlank())Text(product.description,color=MidGray,fontSize=11.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
            if (!product.isAvailable) Text("SOLD OUT", color = Color(0xFFB3261E), fontWeight = FontWeight.Bold, fontSize = 11.sp)
            else if (product.stockQuantity != null) Text("${product.stockQuantity} left", color = MidGray, fontSize = 10.sp)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(money(product.price), color = AyooPink, fontWeight = FontWeight.Bold, fontSize = 15.sp)
                if (product.promoPrice != null && product.regularPrice > product.price) { Spacer(Modifier.width(7.dp)); Text(money(product.regularPrice), color = MidGray, fontSize = 11.sp, textDecoration = TextDecoration.LineThrough) }
            }
        }
        IconButton(onClick = onFavorite,modifier=Modifier.size(34.dp)) { Icon(Icons.Filled.Favorite, "Favorite "+product.name, tint = if (favorite) AyooPink else Color(0xFFD1CDD3)) }
        Spacer(Modifier.width(8.dp))
        Box(Modifier.size(90.dp)) {
            AyooRemoteImage(product.imageUrl,product.emoji,Modifier.fillMaxSize().clip(RoundedCornerShape(8.dp)),ContentScale.Crop)
            val available=product.isAvailable&&canOrder&&(product.stockQuantity==null||product.stockQuantity>0)
            Surface(modifier=Modifier.align(Alignment.BottomEnd).size(34.dp).clickable(enabled=available,onClick=onAdd),shape=CircleShape,color=if(available)AyooPink else Color.LightGray) { Box(contentAlignment=Alignment.Center) { Icon(Icons.Filled.Add,"Add "+product.name,tint=Color.White) } }
        }
    }
}

@Composable
private fun CartScreen(state: AyooState) {
    var orderPlaced by remember { mutableStateOf<OrderSummary?>(null) }
    val checkoutAddresses=(listOfNotNull(state.selectedDeliveryAddress)+state.addresses).distinctBy{it.id}
    var selectedAddressId by remember { mutableStateOf<Long?>(null) }
    var deliveryAddress by remember { mutableStateOf("") }
    var deliveryLatitude by remember { mutableStateOf<Double?>(null) }
    var deliveryLongitude by remember { mutableStateOf<Double?>(null) }
    var paymentMethod by remember { mutableStateOf("wallet") }
    val codGps = rememberCustomerCodState()
    LaunchedEffect(codGps.eligible) { if (!codGps.eligible && paymentMethod=="cod") paymentMethod="wallet" }
    var notes by remember { mutableStateOf("") }
    var tipText by remember { mutableStateOf("0") }
    var promoInput by remember { mutableStateOf("") }
    var appliedPromoCode by remember { mutableStateOf("") }
    var pricingQuote by remember { mutableStateOf<com.jcdevstudio.ayoocustomerapp.core.network.PricingQuote?>(null) }
    var quoteLoading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    if (orderPlaced != null) {
        AlertDialog(
            onDismissRequest = {},
            icon = { Icon(Icons.Filled.CheckCircle, null, tint = GoodGreen, modifier = Modifier.size(52.dp)) },
            title = { Text("Order placed!") },
            text = {
                Text(
                    "${orderPlaced!!.id} is now ${orderPlaced!!.status.lowercase()}. " +
                        "You can follow its status in MyFind or My Orders."
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        orderPlaced = null
                        state.navigate(Screen.MyFind, rememberCurrent = false)
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text("Track order") }
            }
        )
    }

    if (state.cart.isEmpty()) {
        EmptyState("Your cart is empty", "Add food, groceries or pharmacy items to get started.")
        return
    }

    val checkoutStore = state.store(state.cart.first().product.storeId)

    LaunchedEffect(deliveryLatitude, deliveryLongitude, state.subtotal(), appliedPromoCode, checkoutStore.id, state.isLoggedIn) {
        val lat = deliveryLatitude
        val lng = deliveryLongitude
        if (!state.isLoggedIn || lat == null || lng == null) {
            pricingQuote = null
            return@LaunchedEffect
        }
        quoteLoading = true
        state.loadPricingQuote(
            service = "order",
            subtotal = state.subtotal(),
            deliveryLatitude = lat,
            deliveryLongitude = lng,
            vendorId = checkoutStore.id.toLongOrNull(),
            promoCode = appliedPromoCode
        ).onSuccess { pricingQuote = it; error = null }
            .onFailure { ex ->
                pricingQuote = null
                if (appliedPromoCode.isNotBlank()) error = ex.message ?: "Promo code could not be applied."
            }
        quoteLoading = false
    }

    LaunchedEffect(state.isLoggedIn) {
        if (state.isLoggedIn) state.refreshCustomerData()
    }

    LaunchedEffect(checkoutAddresses.toList()) {
        val selected = state.selectedDeliveryAddress
            ?: checkoutAddresses.firstOrNull { it.id == selectedAddressId }
            ?: checkoutAddresses.firstOrNull { it.isDefault }
            ?: checkoutAddresses.firstOrNull()
        if (selected != null) {
            selectedAddressId = selected.id
            deliveryAddress = selected.addressText
            deliveryLatitude = selected.latitude
            deliveryLongitude = selected.longitude
        } else {
            selectedAddressId = null
            deliveryAddress = ""
            deliveryLatitude = null
            deliveryLongitude = null
        }
    }

    Column(Modifier.fillMaxSize()) {
        LazyColumn(
            Modifier.weight(1f),
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            item {
                Text("Your order", fontSize = 21.sp, fontWeight = FontWeight.Bold)
                Text(
                    state.store(state.cart.first().product.storeId).name,
                    color = MidGray,
                    fontSize = 13.sp
                )
            }

            items(state.cart, key = { it.product.id }) { line ->
                Row(
                    Modifier.fillMaxWidth()
                        .clip(RoundedCornerShape(14.dp))
                        .background(Color.White)
                        .border(1.dp, Color(0xFFE9E6EB), RoundedCornerShape(14.dp))
                        .padding(12.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    AyooRemoteImage(
                        imageUrl = line.product.imageUrl,
                        fallback = line.product.emoji,
                        modifier = Modifier.size(58.dp).clip(RoundedCornerShape(10.dp))
                    )
                    Spacer(Modifier.width(10.dp))
                    Column(Modifier.weight(1f)) {
                        Text(line.product.name, fontWeight = FontWeight.Bold, maxLines = 2)
                        Text(money(line.product.price), color = AyooPink, fontWeight = FontWeight.Bold)
                    }
                    QuantityStepper(
                        line.quantity,
                        { state.decrement(line.product) },
                        { state.add(line.product) }
                    )
                }
            }

            item {
                Spacer(Modifier.height(4.dp))
                Text("Checkout", fontSize = 21.sp, fontWeight = FontWeight.Bold)
            }

            item {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    Text("Deliver to", fontWeight = FontWeight.Bold, fontSize = 15.sp, modifier = Modifier.weight(1f))
                    TextButton(onClick = { state.navigate(Screen.Addresses) }) {
                        Text(if (checkoutAddresses.isEmpty()) "Add address" else "Manage")
                    }
                }
                Text(
                    "Use your selected map pin or choose a saved address.",
                    color = MidGray,
                    fontSize = 11.sp
                )
            }

            if (checkoutAddresses.isEmpty()) {
                item {
                    Card(
                        colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF4FC)),
                        shape = RoundedCornerShape(14.dp)
                    ) {
                        Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(Icons.Filled.LocationOn, null, tint = AyooPink)
                                Spacer(Modifier.width(8.dp))
                                Text("No saved delivery address", fontWeight = FontWeight.Bold)
                            }
                            Text("Add your Home, Work or other delivery address in Account first.", color = MidGray, fontSize = 12.sp)
                            OutlinedButton(onClick = { state.navigate(Screen.Addresses) }, modifier = Modifier.fillMaxWidth()) {
                                Text("Open Saved addresses")
                            }
                        }
                    }
                }
            } else {
                item {
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp), contentPadding = PaddingValues(vertical = 4.dp)) {
                        items(checkoutAddresses, key = { it.id }) { saved ->
                            val selected = saved.id == selectedAddressId
                            Surface(
                                modifier = Modifier.clickable {
                                    state.selectedDeliveryAddress=saved;state.defaultAddress=saved.addressText;state.defaultLatitude=saved.latitude;state.defaultLongitude=saved.longitude
                                    selectedAddressId = saved.id
                                    deliveryAddress = saved.addressText
                                    deliveryLatitude = saved.latitude
                                    deliveryLongitude = saved.longitude
                                    error = null
                                },
                                shape = RoundedCornerShape(14.dp),
                                color = if (selected) Color(0xFFFFE6F8) else SoftGray,
                                border = androidx.compose.foundation.BorderStroke(1.dp, if (selected) AyooPink else Color(0xFFE6E2E8))
                            ) {
                                Column(Modifier.width(190.dp).padding(12.dp), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                                    Text(
                                        (if (selected) "✓ " else "") + saved.label + if (saved.isDefault) " • Default" else "",
                                        color = if (selected) AyooPink else Ink,
                                        fontWeight = FontWeight.Bold,
                                        fontSize = 12.sp
                                    )
                                    Text(saved.addressText, color = MidGray, fontSize = 11.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                }
                            }
                        }
                    }
                }
                item {
                    Card(
                        colors = CardDefaults.cardColors(containerColor = AyooPink.copy(alpha = .06f)),
                        shape = RoundedCornerShape(14.dp)
                    ) {
                        Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.Top) {
                            Icon(Icons.Filled.LocationOn, null, tint = AyooPink)
                            Spacer(Modifier.width(9.dp))
                            Column(Modifier.weight(1f)) {
                                Text(checkoutAddresses.firstOrNull { it.id == selectedAddressId }?.label ?: "Selected address", fontWeight = FontWeight.Bold)
                                Text(deliveryAddress, color = MidGray, fontSize = 12.sp)
                                Text("Exact map pin saved", color = GoodGreen, fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
                            }
                        }
                    }
                }
            }

            item {
                Text("Mode of payment", fontWeight = FontWeight.Bold)
                CustomerCodGpsControls(codGps)
                Spacer(Modifier.height(8.dp))
                val paymentChoices=listOf("gcash" to R.drawable.pay_gcash,"paymaya" to R.drawable.pay_maya,"grab_pay" to R.drawable.pay_grabpay,"shopeepay" to R.drawable.pay_shopeepay,"qrph" to R.drawable.pay_qrph,"card" to R.drawable.pay_card,"wallet" to R.drawable.pay_qrph)
                LazyRow(horizontalArrangement=Arrangement.spacedBy(8.dp),contentPadding=PaddingValues(vertical=4.dp)) {
                    if(codGps.eligible) item { OutlinedButton(onClick={paymentMethod="cod";error=null},border=androidx.compose.foundation.BorderStroke(1.dp,if(paymentMethod=="cod")AyooPink else Color.LightGray)){Text("COD",color=if(paymentMethod=="cod")AyooPink else Ink)} }
                    items(paymentChoices,key={it.first}) { (method,icon) ->
                        OutlinedButton(onClick={paymentMethod=method;error=null},border=androidx.compose.foundation.BorderStroke(1.dp,if(paymentMethod==method)AyooPink else Color.LightGray),contentPadding=PaddingValues(horizontal=10.dp,vertical=8.dp)) {
                            if(method=="wallet") Text("AYOO Pay",color=if(paymentMethod==method)AyooPink else Ink)
                            else Image(painterResource(icon),method,Modifier.size(38.dp).clip(RoundedCornerShape(8.dp)))
                        }
                    }
                }
                if (paymentMethod == "wallet") Text("Pay from AYOO Pay. AYOO covers transaction fees.", color = MidGray, fontSize = 11.sp)
            }

            item {
                Text("Promo / voucher", fontWeight = FontWeight.Bold)
                Spacer(Modifier.height(6.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    OutlinedTextField(
                        value = promoInput,
                        onValueChange = { promoInput = it.uppercase().take(50); error = null },
                        label = { Text("Promo code") },
                        singleLine = true,
                        modifier = Modifier.weight(1f)
                    )
                    OutlinedButton(
                        enabled = !quoteLoading && deliveryLatitude != null && deliveryLongitude != null,
                        onClick = { appliedPromoCode = promoInput.trim() }
                    ) { Text(if (quoteLoading) "Checking..." else "Apply") }
                }
                pricingQuote?.promoName?.let { Text("✓ $it", color = GoodGreen, fontSize = 12.sp, fontWeight = FontWeight.SemiBold) }
                if (appliedPromoCode.isNotBlank() && pricingQuote?.promoCode == null && !quoteLoading) {
                    Text("Promo not applied.", color = MidGray, fontSize = 11.sp)
                }
            }

            item {
                Text("Tip your rider", fontWeight = FontWeight.Bold)
                Text("100% of the tip is added to the rider's earnings.", color = MidGray, fontSize = 11.sp)
                Spacer(Modifier.height(7.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOf(0, 20, 50, 100).forEach { amount ->
                        FilterChip(
                            selected = tipText.toDoubleOrNull() == amount.toDouble(),
                            onClick = { tipText = amount.toString() },
                            label = { Text(if (amount == 0) "No tip" else "₱$amount") }
                        )
                    }
                }
                OutlinedTextField(
                    value = tipText,
                    onValueChange = { tipText = it.filter { ch -> ch.isDigit() || ch == '.' }.take(7); error = null },
                    label = { Text("Custom tip (₱)") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
            }

            item {
                OutlinedTextField(
                    value = notes,
                    onValueChange = { notes = it },
                    label = { Text("Order notes (optional)") },
                    modifier = Modifier.fillMaxWidth(),
                    minLines = 2
                )
            }

            if (!checkoutStore.isOpen) { item { Text("This store is currently closed.", color = Color(0xFFB3261E), fontWeight = FontWeight.Bold) } }
            if (checkoutStore.minimumOrder > 0 && state.subtotal() < checkoutStore.minimumOrder) { item { Text("Add ${money(checkoutStore.minimumOrder - state.subtotal())} more to reach the ${money(checkoutStore.minimumOrder)} minimum order.", color = Color(0xFFB3261E), fontSize = 12.sp) } }

            if (error != null) {
                item {
                    Text(
                        error!!,
                        color = Color(0xFFB3261E),
                        fontSize = 13.sp
                    )
                }
            }
        }

        val delivery = pricingQuote?.deliveryFee ?: 18.0
        val discount = pricingQuote?.discountAmount ?: 0.0
        val tipAmount = (tipText.toDoubleOrNull() ?: 0.0).coerceIn(0.0, 5000.0)
        val checkoutTotal = (pricingQuote?.total ?: (state.subtotal() + delivery)) + tipAmount
        Surface(shadowElevation = 8.dp, color = Color.White) {
            Column(Modifier.fillMaxWidth().padding(20.dp).navigationBarsPadding()) {
                Text("Summary", fontSize = 20.sp, fontWeight = FontWeight.Bold)
                SummaryRow("Items (${state.cartCount()})", state.subtotal())
                SummaryRow(if ((pricingQuote?.distanceKm ?: 0.0) > 0) "Delivery fee (${String.format(Locale.US, "%.1f", pricingQuote!!.distanceKm)} km)" else "Delivery fee", delivery)
                if (discount > 0) SummaryRow("Promo discount", -discount)
                if (tipAmount > 0) SummaryRow("Rider tip", tipAmount)
                Divider(Modifier.padding(vertical = 10.dp))
                SummaryRow("Total", checkoutTotal, bold = true)
                Spacer(Modifier.height(10.dp))
                Button(
                    onClick = {
                        if (!state.isLoggedIn) {
                            state.navigate(Screen.Login, rememberCurrent = false)
                            return@Button
                        }
                        when {
                            !checkoutStore.isOpen -> error = "This store is currently closed."
                            checkoutStore.minimumOrder > 0 && state.subtotal() < checkoutStore.minimumOrder -> error = "Minimum order is ${money(checkoutStore.minimumOrder)}."
                            selectedAddressId == null || deliveryAddress.isBlank() -> error = "Choose a delivery address and map pin."
                            deliveryLatitude == null || deliveryLongitude == null -> error = "This saved address needs an exact map pin. Edit it in Account → Saved addresses."
                            else -> scope.launch {
                                error = null
                                val result = state.submitOrder(
                                    deliveryAddress = deliveryAddress,
                                    deliveryLatitude = deliveryLatitude!!,
                                    deliveryLongitude = deliveryLongitude!!,
                                    paymentMethod = paymentMethod,
                                    notes = notes,
                                    promoCode = appliedPromoCode,
                                    tipAmount = tipAmount
                                )
                                result.onSuccess { orderPlaced = it }
                                    .onFailure { error = it.message ?: "Unable to place order." }
                            }
                        }
                    },
                    enabled = !state.orderSubmitting,
                    modifier = Modifier.fillMaxWidth().height(50.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                    shape = RoundedCornerShape(14.dp)
                ) {
                    if (state.orderSubmitting) {
                        CircularProgressIndicator(
                            Modifier.size(22.dp),
                            strokeWidth = 2.dp,
                            color = Color.White
                        )
                    } else {
                        Text(
                            if (state.isLoggedIn) "Place order" else "Log in to place order",
                            fontWeight = FontWeight.Bold
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun DeliveryPinPickerDialog(initialAddress: String, initialLatitude: Double?, initialLongitude: Double?, onDismiss: () -> Unit, onConfirm: (Double,Double,String) -> Unit) {
    SyncedAddressDialog(initialAddress,initialLatitude,initialLongitude,onDismiss,onConfirm)
}

@Composable
private fun QuantityStepper(qty: Int, minus: () -> Unit, plus: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Surface(Modifier.size(28.dp).clickable(onClick = minus), shape = CircleShape, color = SoftGray) { Box(contentAlignment = Alignment.Center) { Icon(Icons.Filled.Remove, null, modifier = Modifier.size(16.dp)) } }
        Text(qty.toString(), Modifier.width(28.dp), textAlign = TextAlign.Center, fontWeight = FontWeight.Bold)
        Surface(Modifier.size(28.dp).clickable(onClick = plus), shape = CircleShape, color = AyooPink) { Box(contentAlignment = Alignment.Center) { Icon(Icons.Filled.Add, null, tint = Color.White, modifier = Modifier.size(16.dp)) } }
    }
}

@Composable
private fun SummaryRow(label: String, amount: Double, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        Text(label, modifier = Modifier.weight(1f), fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal)
        Text(money(amount), fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal, fontSize = if (bold) 18.sp else 14.sp)
    }
}

@Composable
private fun PabiliScreen(state: AyooState) {
    var buyFrom by remember { mutableStateOf("") }
    var deliverTo by remember { mutableStateOf("San Roque, Iligan City") }
    var itemText by remember { mutableStateOf("Flower bouquet with chocolates") }
    var payment by remember { mutableStateOf("Cash on delivery") }
    var booked by remember { mutableStateOf(false) }
    if (booked) AlertDialog(onDismissRequest = { booked = false }, title = { Text("Pabili booked") }, text = { Text("Your Pabili request has been created. A rider will be assigned once available.") }, confirmButton = { TextButton(onClick = { booked = false; state.navigate(Screen.MyFind) }) { Text("Track request", color = AyooPink) } })
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(20.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
        item { Text("Tell us what to buy", fontSize = 23.sp, fontWeight = FontWeight.Bold) }
        item { FieldCard("Where to buy", buyFrom.ifBlank { "Search store or address" }) { buyFrom = if (buyFrom.isBlank()) "Gaisano Mall, Iligan" else buyFrom } }
        item { FieldCard("Where to deliver", deliverTo) { deliverTo = "San Roque, Iligan City" } }
        item {
            Column {
                Text("Order list", fontWeight = FontWeight.Bold, fontSize = 16.sp)
                Spacer(Modifier.height(8.dp))
                BasicTextField(itemText, { itemText = it }, modifier = Modifier.fillMaxWidth().height(100.dp).clip(RoundedCornerShape(14.dp)).background(SoftGray).padding(14.dp), textStyle = MaterialTheme.typography.bodyLarge.copy(color = Ink))
            }
        }
        item {
            Text("Mode of payment", fontWeight = FontWeight.Bold)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("Cash on delivery", "GCash").forEach { p ->
                    OutlinedButton(onClick = { payment = p }, border = androidx.compose.foundation.BorderStroke(1.dp, if (payment == p) AyooPink else Color.LightGray)) { Text(p, color = if (payment == p) AyooPink else Ink) }
                }
            }
        }
        item {
            Surface(shape = RoundedCornerShape(16.dp), color = SoftGray) {
                Row(Modifier.fillMaxWidth().padding(16.dp)) { Text("Delivery fee", Modifier.weight(1f)); Text("₱30", fontSize = 20.sp, fontWeight = FontWeight.Bold) }
            }
        }
        item { Button(onClick = { booked = true }, modifier = Modifier.fillMaxWidth().height(52.dp), colors = ButtonDefaults.buttonColors(containerColor = AyooPink), shape = RoundedCornerShape(14.dp)) { Text("Book order", fontWeight = FontWeight.Bold) } }
    }
}

@Composable
private fun FieldCard(label: String, value: String, onClick: () -> Unit) {
    Surface(modifier = Modifier.fillMaxWidth().clickable(onClick = onClick), shape = RoundedCornerShape(14.dp), color = SoftGray) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Filled.LocationOn, null, tint = AyooPink)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) { Text(label, color = MidGray, fontSize = 11.sp); Text(value, fontWeight = FontWeight.SemiBold) }
            Icon(Icons.Filled.KeyboardArrowRight, null)
        }
    }
}

@Composable
private fun PharmacyScreen(state: AyooState) {
    var imageBitmap by remember { mutableStateOf<ImageBitmap?>(null) }
    val context = LocalContext.current
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicturePreview()) { bmp: Bitmap? -> imageBitmap = bmp?.asImageBitmap() }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            imageBitmap = runCatching { context.contentResolver.openInputStream(uri)?.use { android.graphics.BitmapFactory.decodeStream(it)?.asImageBitmap() } }.getOrNull()
        }
    }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp)) {
        item { SearchEntry { state.navigate(Screen.Search) } }
        item { SectionTitle("Recommended") }
        item {
            LazyRow(contentPadding = PaddingValues(horizontal = 20.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                items(state.stores.filter { it.type == StoreType.PHARMACY }) { store -> SmallStoreTile(store) { state.navigate(Screen.StoreDetail(store.id)) } }
            }
        }
        item {
            Surface(Modifier.fillMaxWidth().padding(20.dp), shape = RoundedCornerShape(16.dp), color = Color(0xFFFFF0FB), border = androidx.compose.foundation.BorderStroke(1.dp, AyooPink.copy(alpha = .35f))) {
                Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                    Text("Upload your prescription here", fontWeight = FontWeight.Bold, fontSize = 17.sp)
                    Spacer(Modifier.height(10.dp))
                    if (imageBitmap != null) Image(imageBitmap!!, "Prescription", Modifier.fillMaxWidth().height(180.dp).clip(RoundedCornerShape(12.dp)), contentScale = ContentScale.Crop)
                    Spacer(Modifier.height(10.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        OutlinedButton(onClick = { camera.launch(null) }) { Icon(Icons.Filled.CameraAlt, null); Spacer(Modifier.width(6.dp)); Text("Take photo") }
                        Button(onClick = { gallery.launch("image/*") }, colors = ButtonDefaults.buttonColors(containerColor = AyooPink)) { Icon(Icons.Filled.Image, null); Spacer(Modifier.width(6.dp)); Text("Gallery") }
                    }
                }
            }
        }
        item { SectionTitle("Pharmacy") }
        items(state.stores.filter { it.type == StoreType.PHARMACY }) { store -> StoreCard(store) { state.navigate(Screen.StoreDetail(store.id)) } }
    }
}

@Composable
private fun SmallStoreTile(store: Store, onClick: () -> Unit) {
    Card(onClick = onClick, modifier = Modifier.width(130.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) {
        Column(Modifier.padding(10.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            AyooRemoteImage(store.imageUrl, store.emoji, Modifier.size(54.dp).clip(RoundedCornerShape(8.dp)))
            Spacer(Modifier.height(6.dp))
            Text(store.name, fontWeight = FontWeight.Bold, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(store.deliveryMinutes, fontSize = 10.sp, color = MidGray)
        }
    }
}

@Composable
private fun ForYouScreen(state: AyooState) {
    SocialStage5Screen(state)
}

@Composable
private fun SocialButton(icon: ImageVector, text: String) {
    Column(horizontalAlignment = Alignment.CenterHorizontally) { Surface(Modifier.size(44.dp), shape = CircleShape, color = Color.Black.copy(alpha=.35f)) { Box(contentAlignment = Alignment.Center) { Icon(icon, null, tint = Color.White) } }; Text(text, color = Color.White, fontSize = 10.sp) }
}

@Composable
private fun MyFindScreen(state: AyooState) {
    var query by remember { mutableStateOf("") }
    var mapViewRef by remember { mutableStateOf<MapView?>(null) }

    LaunchedEffect(Unit) {
        // Vendor pickup coordinates are stored in vendors.latitude / vendors.longitude.
        // Force refresh here so newly changed vendor locations appear immediately in MyFind.
        state.refreshHome(force = true)
        if (state.isLoggedIn) state.refreshCustomerData()
    }

    val mappedStores = state.stores.filter { store ->
        val lat = store.latitude
        val lng = store.longitude
        lat != null && lng != null && lat.isFinite() && lng.isFinite() &&
            lat in -90.0..90.0 && lng in -180.0..180.0 &&
            (query.isBlank() || store.name.contains(query, ignoreCase = true) || store.address.contains(query, ignoreCase = true))
    }

    Column(Modifier.fillMaxSize()) {
        Box(Modifier.fillMaxWidth().weight(1f).background(Color(0xFFF0EFF2))) {
            VendorDiscoveryMap(
                stores = mappedStores,
                customerLatitude = state.defaultLatitude,
                customerLongitude = state.defaultLongitude,
                onMapReady = { mapViewRef = it },
                onStoreClick = { storeId -> state.navigate(Screen.StoreDetail(storeId)) }
            )

            Surface(
                Modifier.align(Alignment.TopCenter).fillMaxWidth().padding(16.dp).height(50.dp),
                shape = RoundedCornerShape(16.dp),
                color = Color.White,
                shadowElevation = 5.dp
            ) {
                Row(Modifier.padding(horizontal = 14.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.Search, null, tint = AyooPink)
                    Spacer(Modifier.width(8.dp))
                    BasicTextField(
                        value = query,
                        onValueChange = { query = it },
                        singleLine = true,
                        modifier = Modifier.weight(1f),
                        decorationBox = { inner ->
                            if (query.isBlank()) Text("Find vendors on the map", color = MidGray)
                            inner()
                        }
                    )
                }
            }

            if (mappedStores.isEmpty()) {
                Surface(
                    modifier = Modifier.align(Alignment.Center).padding(28.dp),
                    shape = RoundedCornerShape(18.dp),
                    color = Color.White.copy(alpha = .94f),
                    shadowElevation = 4.dp
                ) {
                    Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                        Icon(Icons.Filled.LocationOn, null, tint = AyooPink, modifier = Modifier.size(34.dp))
                        Spacer(Modifier.height(8.dp))
                        Text("No mapped vendors yet", fontWeight = FontWeight.Bold)
                        Text(
                            if (query.isBlank()) "Vendors will appear here after they save their store location."
                            else "No mapped vendor matches your search.",
                            color = MidGray,
                            fontSize = 12.sp,
                            textAlign = TextAlign.Center
                        )
                    }
                }
            }

            Surface(
                modifier = Modifier.align(Alignment.BottomStart).padding(16.dp),
                shape = RoundedCornerShape(14.dp),
                color = Color.White.copy(alpha = .94f),
                shadowElevation = 3.dp
            ) {
                Text(
                    "${mappedStores.size} mapped vendor${if (mappedStores.size == 1) "" else "s"}",
                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
                    fontSize = 12.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Ink
                )
            }

            IconButton(
                onClick = {
                    val lat = state.defaultLatitude
                    val lng = state.defaultLongitude
                    if (lat != null && lng != null) {
                        mapViewRef?.controller?.animateTo(GeoPoint(lat, lng))
                        mapViewRef?.controller?.setZoom(16.0)
                    } else {
                        val first = mappedStores.firstOrNull()
                        if (first?.latitude != null && first.longitude != null) {
                            mapViewRef?.controller?.animateTo(GeoPoint(first.latitude!!, first.longitude!!))
                            mapViewRef?.controller?.setZoom(15.0)
                        }
                    }
                },
                modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp).background(Color.White, CircleShape)
            ) {
                Icon(Icons.Filled.MyLocation, null, tint = AyooPink)
            }
        }

        val active = state.orders.firstOrNull { it.status != "Delivered" && it.status != "Cancelled" }
        if (active != null) {
            Surface(shadowElevation = 6.dp, color = Color.White) {
                Column(Modifier.fillMaxWidth().padding(16.dp)) {
                    Text("Active order", fontWeight = FontWeight.Bold, fontSize = 18.sp)
                    Text("${active.id} • ${active.storeName}")
                    Text(active.status, color = AyooPink, fontWeight = FontWeight.SemiBold)
                    Text("ETA ${active.eta}", color = MidGray)
                    if (active.status in listOf("Rider assigned", "Picked up", "On the way")) {
                        Spacer(Modifier.height(10.dp))
                        Button(
                            onClick = { state.navigate(Screen.TrackOrder(active.id)) },
                            colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Icon(Icons.Filled.MyLocation, null)
                            Spacer(Modifier.width(8.dp))
                            Text("Track rider live")
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun VendorDiscoveryMap(
    stores: List<Store>,
    customerLatitude: Double?,
    customerLongitude: Double?,
    onMapReady: (MapView) -> Unit,
    onStoreClick: (String) -> Unit
) {
    val context = LocalContext.current
    var markerIcons by remember { mutableStateOf<Map<String, Drawable>>(emptyMap()) }

    val storeSignature = stores.joinToString("|") { "${it.id}:${it.imageUrl}:${it.latitude}:${it.longitude}" }
    LaunchedEffect(storeSignature) {
        val loaded = mutableMapOf<String, Drawable>()
        for (store in stores) {
            loaded[store.id] = loadVendorProfileMarker(context, store.imageUrl, store.emoji)
        }
        markerIcons = loaded
    }

    AndroidView(
        modifier = Modifier.fillMaxSize(),
        factory = { mapContext ->
            Configuration.getInstance().userAgentValue = mapContext.packageName
            MapView(mapContext).apply {
                setTileSource(TileSourceFactory.MAPNIK)
                setMultiTouchControls(true)
                minZoomLevel = 4.0
                maxZoomLevel = 20.0
                controller.setZoom(12.0)
                controller.setCenter(GeoPoint(14.5995, 120.9842))
                onMapReady(this)
            }
        },
        update = { mapView ->
            onMapReady(mapView)
            mapView.overlays.clear()

            stores.forEach { store ->
                val lat = store.latitude ?: return@forEach
                val lng = store.longitude ?: return@forEach
                val marker = Marker(mapView).apply {
                    position = GeoPoint(lat, lng)
                    title = store.name
                    snippet = store.address.ifBlank { store.subtitle }
                    icon = markerIcons[store.id] ?: createVendorProfileMarker(context, null, store.emoji)
                    setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                    setOnMarkerClickListener { clicked, _ ->
                        clicked.showInfoWindow()
                        onStoreClick(store.id)
                        true
                    }
                }
                mapView.overlays.add(marker)
            }

            if (customerLatitude != null && customerLongitude != null &&
                customerLatitude.isFinite() && customerLongitude.isFinite()) {
                val customerMarker = Marker(mapView).apply {
                    position = GeoPoint(customerLatitude, customerLongitude)
                    title = "Your saved location"
                    icon = createAyooMapMarker(context, AyooMapMarkerKind.CUSTOMER)
                    setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                }
                mapView.overlays.add(customerMarker)
            }

            val points = buildList {
                stores.forEach { s ->
                    val lat = s.latitude
                    val lng = s.longitude
                    if (lat != null && lng != null) add(GeoPoint(lat, lng))
                }
                if (customerLatitude != null && customerLongitude != null) add(GeoPoint(customerLatitude, customerLongitude))
            }
            val fitKey = points.joinToString("|") { "%.5f,%.5f".format(Locale.US, it.latitude, it.longitude) }
            if (points.isNotEmpty() && mapView.tag != fitKey) {
                mapView.tag = fitKey
                mapView.post {
                    if (points.size == 1) {
                        mapView.controller.setCenter(points.first())
                        mapView.controller.setZoom(16.0)
                    } else {
                        mapView.zoomToBoundingBox(BoundingBox.fromGeoPoints(points), true, 110)
                    }
                }
            }
            mapView.invalidate()
        }
    )
}

private suspend fun loadVendorProfileMarker(context: Context, imageUrl: String?, fallbackEmoji: String): Drawable {
    val bitmap = loadAyooCachedBitmap(context.applicationContext, imageUrl)
    return createVendorProfileMarker(context, bitmap, fallbackEmoji)
}

private fun createVendorProfileMarker(context: Context, source: Bitmap?, fallbackEmoji: String): Drawable {
    val density = context.resources.displayMetrics.density
    val width = (58f * density).roundToInt().coerceAtLeast(58)
    val height = (70f * density).roundToInt().coerceAtLeast(70)
    val centerX = width / 2f
    val centerY = width / 2f
    val outerRadius = width * .46f
    val innerRadius = width * .39f
    val bitmap = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888)
    val canvas = Canvas(bitmap)
    val paint = Paint(Paint.ANTI_ALIAS_FLAG)

    paint.color = android.graphics.Color.WHITE
    canvas.drawCircle(centerX, centerY, outerRadius, paint)
    paint.color = android.graphics.Color.parseColor("#8A2BE2")
    canvas.drawCircle(centerX, centerY, outerRadius - 2f * density, paint)

    val tail = Path().apply {
        moveTo(centerX - 10f * density, centerY + outerRadius * .68f)
        lineTo(centerX, height - 2f * density)
        lineTo(centerX + 10f * density, centerY + outerRadius * .68f)
        close()
    }
    canvas.drawPath(tail, paint)

    val save = canvas.save()
    val clip = Path().apply { addCircle(centerX, centerY, innerRadius, Path.Direction.CW) }
    canvas.clipPath(clip)
    if (source != null && source.width > 0 && source.height > 0) {
        val side = minOf(source.width, source.height)
        val left = (source.width - side) / 2
        val top = (source.height - side) / 2
        canvas.drawBitmap(
            source,
            Rect(left, top, left + side, top + side),
            RectF(centerX - innerRadius, centerY - innerRadius, centerX + innerRadius, centerY + innerRadius),
            Paint(Paint.ANTI_ALIAS_FLAG or Paint.FILTER_BITMAP_FLAG)
        )
    } else {
        paint.color = android.graphics.Color.WHITE
        canvas.drawCircle(centerX, centerY, innerRadius, paint)
        paint.color = android.graphics.Color.parseColor("#8A2BE2")
        paint.textAlign = Paint.Align.CENTER
        paint.textSize = innerRadius * .95f
        val baseline = centerY - (paint.descent() + paint.ascent()) / 2f
        canvas.drawText(fallbackEmoji.ifBlank { "🛍️" }, centerX, baseline, paint)
    }
    canvas.restoreToCount(save)

    return BitmapDrawable(context.resources, bitmap)
}

@Composable
private fun TrackingRouteScreen(state: AyooState, orderNo: String) {
    BackHandler { state.back() }
    Column(Modifier.fillMaxSize().background(SoftGray)) {
        Surface(
            modifier = Modifier.fillMaxWidth().zIndex(20f),
            shadowElevation = 3.dp,
            color = Color.White
        ) {
            Column(Modifier.fillMaxWidth().statusBarsPadding()) {
                Row(
                    Modifier.fillMaxWidth().height(56.dp).padding(horizontal = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    IconButton(onClick = state::back) {
                        Icon(Icons.Filled.ArrowBack, contentDescription = "Back")
                    }
                    Text(
                        "Track rider",
                        fontWeight = FontWeight.Bold,
                        fontSize = 18.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }
        }
        Box(Modifier.fillMaxWidth().weight(1f).clipToBounds()) {
            TrackingScreen(state, orderNo)
        }
    }
}

@Composable
private fun TrackingScreen(state: AyooState, orderNo: String) {
    val context = LocalContext.current
    var showChat by remember(orderNo) { mutableStateOf(false) }
    var tracking by remember(orderNo) { mutableStateOf<OrderTracking?>(null) }
    var roadRoute by remember(orderNo) { mutableStateOf<RoadRoute?>(null) }
    var loading by remember(orderNo) { mutableStateOf(true) }
    var error by remember(orderNo) { mutableStateOf<String?>(null) }

    LaunchedEffect(orderNo) {
        var pollCount = 0
        var lastRouteMode = ""
        while (true) {
            val result = state.loadTracking(orderNo)
            if (result.isSuccess) {
                val fresh = result.getOrThrow()
                tracking = fresh
                error = null

                val stops = routeStopsFor(fresh)
                val routeMode = if (fresh.status.lowercase() in listOf("picked_up", "on_the_way", "delivered")) {
                    "delivery"
                } else {
                    "pickup"
                }
                val shouldRefreshRoute = stops.size >= 2 &&
                    (roadRoute == null || pollCount % 3 == 0 || routeMode != lastRouteMode)

                if (shouldRefreshRoute) {
                    val routeResult = state.loadRoadRoute(stops)
                    roadRoute = routeResult.getOrElse { approximateRoadRoute(stops) }
                    lastRouteMode = routeMode
                }
            } else {
                error = result.exceptionOrNull()?.message ?: "Unable to load rider location."
            }

            loading = false
            pollCount++
            if (tracking?.status in listOf("delivered", "cancelled")) break
            delay(5_000)
        }
    }

    val data = tracking

    if (showChat) {
        CustomerOrderChatScreen(
            state = state,
            orderNo = orderNo,
            otherName = data?.rider?.name ?: "AYOO Rider",
            onBack = { showChat = false }
        )
        return
    }

    if (loading && data == null) {
        Box(
            Modifier.fillMaxSize().background(SoftGray),
            contentAlignment = Alignment.Center
        ) {
            CircularProgressIndicator(color = AyooPink)
        }
    } else {
        Column(Modifier.fillMaxSize().background(SoftGray)) {
            val riderLocation = data?.rider?.location
            if (riderLocation != null) {
                RiderLiveMap(
                    riderLat = riderLocation.latitude,
                    riderLng = riderLocation.longitude,
                    storeLat = data.storeLocation?.latitude,
                    storeLng = data.storeLocation?.longitude,
                    deliveryLat = data.deliveryLocation?.latitude,
                    deliveryLng = data.deliveryLocation?.longitude,
                    roadRoute = roadRoute,
                    modifier = Modifier.fillMaxWidth().weight(1f)
                )
            } else {
                Box(
                    Modifier.fillMaxWidth().weight(1f).background(Color(0xFFE9E7EC)),
                    contentAlignment = Alignment.Center
                ) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        modifier = Modifier.padding(24.dp)
                    ) {
                        Icon(Icons.Filled.MyLocation, null, tint = AyooPink, modifier = Modifier.size(44.dp))
                        Spacer(Modifier.height(10.dp))
                        Text("Waiting for rider GPS", fontWeight = FontWeight.Bold, fontSize = 18.sp)
                        Text(
                            if (data?.rider == null) {
                                "A rider has not been assigned yet."
                            } else {
                                "The assigned rider has not sent a GPS position yet."
                            },
                            color = MidGray,
                            textAlign = TextAlign.Center
                        )
                    }
                }
            }

            Surface(color = Color.White, shadowElevation = 8.dp) {
                Column(
                    Modifier.fillMaxWidth().padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(data?.storeName ?: "AYOO order", fontWeight = FontWeight.Bold, fontSize = 18.sp)
                            Text(orderNo, color = MidGray, fontSize = 12.sp)
                        }
                        Surface(shape = RoundedCornerShape(999.dp), color = AyooPink.copy(alpha = .10f)) {
                            Text(
                                data?.statusLabel ?: "Loading",
                                color = AyooPink,
                                fontWeight = FontWeight.SemiBold,
                                modifier = Modifier.padding(horizontal = 12.dp, vertical = 7.dp)
                            )
                        }
                    }

                    roadRoute?.let { route ->
                        Surface(
                            color = Color(0xFFFFF4FC),
                            shape = RoundedCornerShape(14.dp)
                        ) {
                            Row(
                                Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 10.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Icon(
                                    Icons.Filled.Map,
                                    contentDescription = null,
                                    tint = AyooPink,
                                    modifier = Modifier.size(22.dp)
                                )
                                Spacer(Modifier.width(9.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(
                                        if (data?.status?.lowercase() in listOf("picked_up", "on_the_way", "delivered")) {
                                            "Route to your location"
                                        } else {
                                            "Route via pickup"
                                        },
                                        fontWeight = FontWeight.SemiBold,
                                        fontSize = 12.sp
                                    )
                                    Text(
                                        if (route.approximate) "Approximate road distance" else "Live road route",
                                        color = MidGray,
                                        fontSize = 10.sp
                                    )
                                }
                                Column(horizontalAlignment = Alignment.End) {
                                    Text(formatRouteDistance(route.distanceMeters), fontWeight = FontWeight.Bold, fontSize = 15.sp)
                                    Text("ETA ${formatRouteEta(route.durationSeconds)}", color = GoodGreen, fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                                }
                            }
                        }
                    }

                    data?.rider?.let { rider ->
                        Divider()
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Surface(
                                Modifier.size(42.dp),
                                shape = CircleShape,
                                color = AyooPink.copy(alpha = .12f)
                            ) {
                                Box(contentAlignment = Alignment.Center) {
                                    Icon(Icons.Filled.MyLocation, null, tint = AyooPink)
                                }
                            }
                            Spacer(Modifier.width(10.dp))
                            Column(Modifier.weight(1f)) {
                                Text(rider.name, fontWeight = FontWeight.SemiBold)
                                Text(
                                    if (rider.locationFresh) {
                                        "Live location • updating every few seconds"
                                    } else {
                                        "Last known rider location"
                                    },
                                    color = if (rider.locationFresh) GoodGreen else MidGray,
                                    fontSize = 12.sp
                                )
                            }
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(onClick = { showChat = true }, modifier = Modifier.weight(1f)) {
                                Icon(Icons.Filled.Comment, contentDescription = "Message")
                                Spacer(Modifier.width(6.dp))
                                Text("Message")
                            }
                            OutlinedButton(
                                onClick = { rider.phone?.let { dialPhoneWithSim(context, it) } },
                                enabled = !rider.phone.isNullOrBlank(),
                                modifier = Modifier.weight(1f)
                            ) {
                                Icon(Icons.Filled.Call, contentDescription = "Call")
                                Spacer(Modifier.width(6.dp))
                                Text("Call")
                            }
                        }
                    }

                    if (!data?.storeAddress.isNullOrBlank()) {
                        TrackingAddressRow(
                            label = "Pickup",
                            address = data!!.storeAddress,
                            icon = Icons.Filled.Storefront,
                            tint = Color(0xFF6D55E7)
                        )
                    }
                    if (!data?.deliveryAddress.isNullOrBlank()) {
                        TrackingAddressRow(
                            label = "Deliver to",
                            address = data!!.deliveryAddress,
                            icon = Icons.Filled.Home,
                            tint = GoodGreen
                        )
                    }

                    if (data != null && (data.storeLocation == null || data.deliveryLocation == null)) {
                        Text(
                            "Rider GPS is live. Pickup/drop-off map pins will appear once those addresses have saved coordinates.",
                            color = MidGray,
                            fontSize = 11.sp
                        )
                    }
                    if (error != null) {
                        Text(error!!, color = Color(0xFFB3261E), fontSize = 12.sp)
                    }
                }
            }
        }
    }
}

@Composable
internal fun CustomerOrderChatScreen(
    state: AyooState,
    orderNo: String,
    otherName: String,
    onBack: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val messages = remember(orderNo) { mutableStateListOf<OrderMessage>() }
    val listState = rememberLazyListState()
    var text by remember(orderNo) { mutableStateOf("") }
    var loading by remember(orderNo) { mutableStateOf(true) }
    var sending by remember(orderNo) { mutableStateOf(false) }
    var error by remember(orderNo) { mutableStateOf<String?>(null) }
    BackHandler(onBack = onBack)

    fun replaceMessages(fresh: List<OrderMessage>) { messages.clear(); messages.addAll(fresh) }
    fun sendImage(rawBytes: ByteArray) {
        if (sending) return
        sending = true
        scope.launch {
            runCatching { ImageUploadOptimizer.toWebp(rawBytes, maxSide = 1600, quality = 78) }
                .fold(
                    onSuccess = { webp -> state.sendOrderImageMessage(orderNo, webp, text.trim()).onSuccess { fresh -> replaceMessages(fresh); text=""; error=null }.onFailure { error=it.message ?: "Unable to send image." } },
                    onFailure = { error = it.message ?: "Unable to prepare image." }
                )
            sending = false
        }
    }
    val galleryLauncher = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) runCatching { context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: error("Unable to read selected image.") }
            .onSuccess(::sendImage).onFailure { error = it.message ?: "Unable to read selected image." }
    }
    val cameraLauncher = rememberLauncherForActivityResult(ActivityResultContracts.TakePicturePreview()) { bitmap ->
        if (bitmap != null) runCatching { ByteArrayOutputStream().also { bitmap.compress(Bitmap.CompressFormat.PNG,100,it) }.toByteArray() }
            .onSuccess(::sendImage).onFailure { error = it.message ?: "Unable to prepare camera image." }
    }
    LaunchedEffect(orderNo) {
        while (true) {
            state.loadOrderMessages(orderNo).onSuccess { replaceMessages(it); error=null }.onFailure { error=it.message ?: "Unable to load messages." }
            loading=false; delay(3_000)
        }
    }
    LaunchedEffect(messages.size) { if (messages.isNotEmpty()) listState.animateScrollToItem(messages.lastIndex) }

    Surface(Modifier.fillMaxSize(), color = Color(0xFFFAF8FC)) {
        Column(Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding().imePadding()) {
            Surface(color=Color.White,shadowElevation=2.dp) {
                Row(Modifier.fillMaxWidth().padding(horizontal=8.dp,vertical=9.dp),verticalAlignment=Alignment.CenterVertically) {
                    IconButton(onClick=onBack){Icon(Icons.Filled.ArrowBack,"Back",tint=Color(0xFF5B3CC4))}
                    Surface(shape=CircleShape,color=Color(0xFFF0EAFE),modifier=Modifier.size(42.dp)){Box(contentAlignment=Alignment.Center){Text(otherName.take(1).uppercase(),color=Color(0xFF5B3CC4),fontWeight=FontWeight.Black)}}
                    Column(Modifier.weight(1f).padding(start=10.dp)){Text(otherName,fontWeight=FontWeight.Black,fontSize=16.sp);Text("Order $orderNo • Active now",color=GoodGreen,fontSize=10.sp)}
                    Icon(Icons.Filled.MoreVert,null,tint=MidGray)
                }
            }
            if (loading) Box(Modifier.weight(1f).fillMaxWidth(),contentAlignment=Alignment.Center){CircularProgressIndicator(color=AyooPink)}
            else LazyColumn(state=listState,modifier=Modifier.weight(1f).fillMaxWidth().padding(horizontal=12.dp),verticalArrangement=Arrangement.spacedBy(7.dp),contentPadding=PaddingValues(vertical=14.dp)) {
                if(messages.isEmpty())item{Text("Order updates and messages will appear here.",color=MidGray,fontSize=12.sp)}
                items(messages,key={it.id}){message->
                    val system=message.senderRole=="system"
                    Row(Modifier.fillMaxWidth(),horizontalArrangement=if(system)Arrangement.Center else if(message.isMine)Arrangement.End else Arrangement.Start){
                        Surface(shape=RoundedCornerShape(18.dp),color=when{system->Color(0xFFF1ECF8);message.isMine->Color(0xFF5B3CC4);else->Color.White},shadowElevation=if(message.isMine||system)0.dp else 1.dp){
                            Column(Modifier.fillMaxWidth(if(system).86f else .78f).padding(horizontal=12.dp,vertical=9.dp)){
                                if(!system&&!message.isMine)Text(message.senderName,color=Color(0xFF5B3CC4),fontSize=10.sp,fontWeight=FontWeight.Bold)
                                if(!message.imageUrl.isNullOrBlank()){AyooRemoteImage(message.imageUrl,"Image",Modifier.fillMaxWidth().height(180.dp).clip(RoundedCornerShape(12.dp)),ContentScale.Crop);if(message.message.isNotBlank())Spacer(Modifier.height(5.dp))}
                                if(message.message.isNotBlank())Text(message.message,color=if(message.isMine)Color.White else Ink,fontSize=14.sp,textAlign=if(system)TextAlign.Center else TextAlign.Start)
                                Text(message.createdAt,color=if(message.isMine)Color.White.copy(alpha=.65f) else MidGray,fontSize=8.sp,modifier=Modifier.align(Alignment.End))
                            }
                        }
                    }
                }
            }
            error?.let{Text(it,color=Color(0xFFB3261E),fontSize=11.sp,modifier=Modifier.padding(horizontal=14.dp,vertical=3.dp))}
            Surface(color=Color.White,shadowElevation=6.dp){
                Row(Modifier.fillMaxWidth().padding(7.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(2.dp)){
                    IconButton(onClick={cameraLauncher.launch(null)},enabled=!sending){Icon(Icons.Filled.CameraAlt,"Camera",tint=Color(0xFF5B3CC4))}
                    IconButton(onClick={galleryLauncher.launch("image/*")},enabled=!sending){Icon(Icons.Filled.Image,"Gallery",tint=Color(0xFF5B3CC4))}
                    OutlinedTextField(value=text,onValueChange={text=it.take(1000)},placeholder={Text("Message...")},modifier=Modifier.weight(1f),maxLines=3,shape=RoundedCornerShape(22.dp))
                    IconButton(onClick={val outgoing=text.trim();if(outgoing.isNotEmpty()&&!sending){sending=true;scope.launch{state.sendOrderMessage(orderNo,outgoing).onSuccess{fresh->replaceMessages(fresh);text="";error=null}.onFailure{error=it.message?:"Unable to send message."};sending=false}}},enabled=text.isNotBlank()&&!sending){Icon(Icons.Filled.Send,"Send",tint=Color(0xFF5B3CC4))}
                }
            }
        }
    }
}

private fun dialPhoneWithSim(context: Context, phone: String) {
    if (phone.isBlank()) return
    val intent = Intent(Intent.ACTION_DIAL, Uri.parse("tel:${Uri.encode(phone)}"))
    runCatching { context.startActivity(intent) }
}

private fun routeStopsFor(data: OrderTracking): List<ApiGeoPoint> {
    val rider = data.rider?.location ?: return emptyList()
    val stops = mutableListOf(rider)
    val status = data.status.lowercase()

    if (status !in listOf("picked_up", "on_the_way", "delivered")) {
        data.storeLocation?.let(stops::add)
    }
    data.deliveryLocation?.let(stops::add)

    return stops.distinctBy { "%.6f,%.6f".format(Locale.US, it.latitude, it.longitude) }
}

private fun approximateRoadRoute(stops: List<ApiGeoPoint>): RoadRoute {
    if (stops.size < 2) return RoadRoute(emptyList(), 0.0, 0.0, approximate = true)

    var straightMeters = 0.0
    for (i in 0 until stops.lastIndex) {
        straightMeters += haversineMeters(stops[i], stops[i + 1])
    }

    // A small road-factor keeps the fallback closer to normal city driving than a
    // pure straight-line estimate. The normal path uses the OSRM road network.
    val estimatedRoadMeters = straightMeters * 1.18
    val secondsAtCitySpeed = estimatedRoadMeters / (24_000.0 / 3600.0)
    return RoadRoute(
        points = stops,
        distanceMeters = estimatedRoadMeters,
        durationSeconds = secondsAtCitySpeed.coerceAtLeast(60.0),
        approximate = true
    )
}

private fun haversineMeters(a: ApiGeoPoint, b: ApiGeoPoint): Double {
    val earthRadius = 6_371_000.0
    val lat1 = Math.toRadians(a.latitude)
    val lat2 = Math.toRadians(b.latitude)
    val deltaLat = Math.toRadians(b.latitude - a.latitude)
    val deltaLng = Math.toRadians(b.longitude - a.longitude)
    val h = sin(deltaLat / 2) * sin(deltaLat / 2) +
        cos(lat1) * cos(lat2) * sin(deltaLng / 2) * sin(deltaLng / 2)
    return earthRadius * 2 * atan2(sqrt(h), sqrt(1 - h))
}

private fun formatRouteDistance(meters: Double): String {
    return if (meters < 1_000) {
        "${meters.coerceAtLeast(0.0).roundToInt()} m"
    } else {
        String.format(Locale.US, "%.1f km", meters / 1_000.0)
    }
}

private fun formatRouteEta(seconds: Double): String {
    val minutes = ceil(seconds.coerceAtLeast(0.0) / 60.0).toInt().coerceAtLeast(1)
    return if (minutes < 60) "$minutes min" else "${minutes / 60}h ${minutes % 60}m"
}

@Composable
private fun TrackingAddressRow(
    label: String,
    address: String,
    icon: ImageVector,
    tint: Color
) {
    Row(verticalAlignment = Alignment.Top) {
        Surface(
            modifier = Modifier.size(28.dp),
            shape = CircleShape,
            color = tint.copy(alpha = .10f)
        ) {
            Box(contentAlignment = Alignment.Center) {
                Icon(icon, null, tint = tint, modifier = Modifier.size(17.dp))
            }
        }
        Spacer(Modifier.width(8.dp))
        Column {
            Text(label, fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
            Text(address, color = MidGray, fontSize = 12.sp)
        }
    }
}

private enum class AyooMapMarkerKind { RIDER, STORE, CUSTOMER }

private fun createAyooMapMarker(context: Context, kind: AyooMapMarkerKind): Drawable {
    val density = context.resources.displayMetrics.density
    fun px(value: Float): Float = value * density

    val width = px(48f).roundToInt()
    val height = px(58f).roundToInt()
    val bitmap = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888)
    val canvas = Canvas(bitmap)
    val cx = width / 2f
    val cy = px(22f)
    val outerRadius = px(20f)
    val innerRadius = px(17.5f)

    val markerColor = when (kind) {
        AyooMapMarkerKind.RIDER -> android.graphics.Color.parseColor("#FF00B7")
        AyooMapMarkerKind.STORE -> android.graphics.Color.parseColor("#6D55E7")
        AyooMapMarkerKind.CUSTOMER -> android.graphics.Color.parseColor("#20A96B")
    }

    val fill = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.FILL }
    val stroke = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeCap = Paint.Cap.ROUND
        strokeJoin = Paint.Join.ROUND
    }

    // White outline + colored map pin body.
    fill.color = android.graphics.Color.WHITE
    canvas.drawCircle(cx, cy, outerRadius, fill)
    val outerTip = Path().apply {
        moveTo(cx - px(8f), cy + px(14f))
        lineTo(cx + px(8f), cy + px(14f))
        lineTo(cx, px(56f))
        close()
    }
    canvas.drawPath(outerTip, fill)

    fill.color = markerColor
    canvas.drawCircle(cx, cy, innerRadius, fill)
    val innerTip = Path().apply {
        moveTo(cx - px(6.5f), cy + px(13f))
        lineTo(cx + px(6.5f), cy + px(13f))
        lineTo(cx, px(52.5f))
        close()
    }
    canvas.drawPath(innerTip, fill)

    fill.color = android.graphics.Color.WHITE
    stroke.color = android.graphics.Color.WHITE
    stroke.strokeWidth = px(2.1f)

    when (kind) {
        AyooMapMarkerKind.RIDER -> {
            // Clean scooter symbol.
            stroke.strokeWidth = px(2.2f)
            canvas.drawCircle(cx - px(8f), cy + px(5f), px(3.3f), stroke)
            canvas.drawCircle(cx + px(8f), cy + px(5f), px(3.3f), stroke)
            val body = Path().apply {
                moveTo(cx - px(6f), cy + px(2f))
                lineTo(cx + px(2f), cy + px(2f))
                lineTo(cx + px(6f), cy - px(4f))
                lineTo(cx + px(10f), cy - px(4f))
            }
            canvas.drawPath(body, stroke)
            canvas.drawLine(cx + px(5f), cy - px(7f), cx + px(8f), cy - px(4f), stroke)
            canvas.drawLine(cx - px(3f), cy - px(1f), cx + px(2f), cy - px(1f), stroke)
        }
        AyooMapMarkerKind.STORE -> {
            // Storefront / awning symbol.
            stroke.strokeWidth = px(2f)
            canvas.drawRect(cx - px(9f), cy - px(2f), cx + px(9f), cy + px(9f), stroke)
            canvas.drawLine(cx - px(10f), cy - px(7f), cx + px(10f), cy - px(7f), stroke)
            canvas.drawLine(cx - px(10f), cy - px(7f), cx - px(8f), cy - px(2f), stroke)
            canvas.drawLine(cx + px(10f), cy - px(7f), cx + px(8f), cy - px(2f), stroke)
            canvas.drawLine(cx - px(3f), cy - px(7f), cx - px(2f), cy - px(2f), stroke)
            canvas.drawLine(cx + px(3f), cy - px(7f), cx + px(2f), cy - px(2f), stroke)
            canvas.drawRect(cx + px(2f), cy + px(3f), cx + px(6f), cy + px(9f), stroke)
        }
        AyooMapMarkerKind.CUSTOMER -> {
            // Home / drop-off symbol.
            stroke.strokeWidth = px(2.2f)
            val roof = Path().apply {
                moveTo(cx - px(10f), cy - px(1f))
                lineTo(cx, cy - px(10f))
                lineTo(cx + px(10f), cy - px(1f))
            }
            canvas.drawPath(roof, stroke)
            canvas.drawLine(cx - px(7f), cy - px(2f), cx - px(7f), cy + px(9f), stroke)
            canvas.drawLine(cx + px(7f), cy - px(2f), cx + px(7f), cy + px(9f), stroke)
            canvas.drawLine(cx - px(7f), cy + px(9f), cx + px(7f), cy + px(9f), stroke)
            canvas.drawRect(cx - px(2f), cy + px(3f), cx + px(2f), cy + px(9f), stroke)
        }
    }

    return BitmapDrawable(context.resources, bitmap)
}

@Composable
private fun RiderLiveMap(
    riderLat: Double,
    riderLng: Double,
    storeLat: Double?,
    storeLng: Double?,
    deliveryLat: Double?,
    deliveryLng: Double?,
    roadRoute: RoadRoute?,
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val riderPoint = remember(riderLat, riderLng) { GeoPoint(riderLat, riderLng) }
    val riderIcon = remember(context) { createAyooMapMarker(context, AyooMapMarkerKind.RIDER) }
    val storeIcon = remember(context) { createAyooMapMarker(context, AyooMapMarkerKind.STORE) }
    val customerIcon = remember(context) { createAyooMapMarker(context, AyooMapMarkerKind.CUSTOMER) }

    Box(modifier = modifier.background(Color(0xFFE9E7EC))) {
        AndroidView(
            modifier = Modifier.fillMaxSize(),
            factory = { mapContext ->
                Configuration.getInstance().userAgentValue =
                    "AYOO/1.0 (com.jcdevstudio.ayoocustomerapp)"

                MapView(mapContext).apply {
                    setTileSource(TileSourceFactory.MAPNIK)
                    setMultiTouchControls(true)
                    minZoomLevel = 3.0
                    maxZoomLevel = 20.0
                    controller.setZoom(16.0)
                    controller.setCenter(riderPoint)

                    overlays.add(
                        Marker(this).apply {
                            position = riderPoint
                            setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                            title = "AYOO Rider"
                            snippet = "Live rider location"
                            icon = riderIcon
                        }
                    )
                }
            },
            update = { mapView ->
                fun upsertMarker(
                    title: String,
                    point: GeoPoint,
                    snippet: String,
                    markerIcon: Drawable
                ) {
                    val marker = mapView.overlays
                        .filterIsInstance<Marker>()
                        .firstOrNull { it.title == title }
                        ?: Marker(mapView).also { created ->
                            created.setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                            created.title = title
                            mapView.overlays.add(created)
                        }
                    marker.position = point
                    marker.snippet = snippet
                    marker.icon = markerIcon
                }

                fun removeMarker(title: String) {
                    mapView.overlays.removeAll { overlay ->
                        overlay is Marker && overlay.title == title
                    }
                }

                fun upsertRoute(points: List<GeoPoint>) {
                    val shadow = mapView.overlays
                        .filterIsInstance<Polyline>()
                        .firstOrNull { it.title == "AYOO Route Shadow" }
                        ?: Polyline(mapView).also { created ->
                            created.title = "AYOO Route Shadow"
                            created.outlinePaint.color = android.graphics.Color.WHITE
                            created.outlinePaint.alpha = 225
                            created.outlinePaint.strokeWidth = 9f * mapView.context.resources.displayMetrics.density
                            mapView.overlays.add(0, created)
                        }
                    shadow.setPoints(points)

                    val line = mapView.overlays
                        .filterIsInstance<Polyline>()
                        .firstOrNull { it.title == "AYOO Route" }
                        ?: Polyline(mapView).also { created ->
                            created.title = "AYOO Route"
                            created.outlinePaint.color = android.graphics.Color.parseColor("#FF00B7")
                            created.outlinePaint.alpha = 235
                            created.outlinePaint.strokeWidth = 5f * mapView.context.resources.displayMetrics.density
                            mapView.overlays.add(1.coerceAtMost(mapView.overlays.size), created)
                        }
                    line.setPoints(points)
                }

                fun removeRoute() {
                    mapView.overlays.removeAll { overlay ->
                        overlay is Polyline && (overlay.title == "AYOO Route" || overlay.title == "AYOO Route Shadow")
                    }
                }

                val liveRiderPoint = GeoPoint(riderLat, riderLng)
                upsertMarker("AYOO Rider", liveRiderPoint, "Live rider location", riderIcon)

                if (storeLat != null && storeLng != null) {
                    upsertMarker("Pickup", GeoPoint(storeLat, storeLng), "Store pickup", storeIcon)
                } else {
                    removeMarker("Pickup")
                }

                if (deliveryLat != null && deliveryLng != null) {
                    upsertMarker("Deliver to", GeoPoint(deliveryLat, deliveryLng), "Your delivery location", customerIcon)
                } else {
                    removeMarker("Deliver to")
                }

                val routeGeoPoints = roadRoute?.points
                    ?.map { GeoPoint(it.latitude, it.longitude) }
                    .orEmpty()
                if (routeGeoPoints.size >= 2) {
                    upsertRoute(routeGeoPoints)
                } else {
                    removeRoute()
                }

                val visiblePoints = if (routeGeoPoints.size >= 2) {
                    routeGeoPoints
                } else {
                    mutableListOf<GeoPoint>(liveRiderPoint).apply {
                        if (storeLat != null && storeLng != null) add(GeoPoint(storeLat, storeLng))
                        if (deliveryLat != null && deliveryLng != null) add(GeoPoint(deliveryLat, deliveryLng))
                    }
                }

                if (visiblePoints.size >= 2) {
                    val fitKey = "${storeLat ?: 0.0}:${storeLng ?: 0.0}:${deliveryLat ?: 0.0}:${deliveryLng ?: 0.0}:${routeGeoPoints.size}"
                    if (mapView.tag != fitKey) {
                        mapView.tag = fitKey
                        mapView.post {
                            mapView.zoomToBoundingBox(BoundingBox.fromGeoPoints(visiblePoints), true, 80)
                        }
                    }
                } else {
                    mapView.controller.setCenter(liveRiderPoint)
                    if (mapView.zoomLevelDouble < 14.0) {
                        mapView.controller.setZoom(16.0)
                    }
                }
                mapView.invalidate()
            }
        )

        Surface(
            modifier = Modifier.align(Alignment.BottomEnd).padding(6.dp),
            color = Color.White.copy(alpha = .88f),
            shape = RoundedCornerShape(4.dp)
        ) {
            Text(
                "© OpenStreetMap contributors",
                modifier = Modifier.padding(horizontal = 6.dp, vertical = 3.dp),
                fontSize = 9.sp,
                color = MidGray
            )
        }
    }
}


@Composable
private fun NearbyScreen(state: AyooState) { MyFindScreen(state) }

@Composable
private fun OrdersScreen(state: AyooState) {
    LaunchedEffect(Unit) {
        if (state.isLoggedIn) state.refreshCustomerData()
    }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (state.customerDataLoading) {
            item {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = AyooPink)
                }
            }
        }
        if (state.customerDataError != null) {
            item {
                Text(
                    state.customerDataError!!,
                    color = Color(0xFFB3261E),
                    fontSize = 13.sp
                )
            }
        }
        if (!state.customerDataLoading && state.orders.isEmpty()) {
            item { EmptyState("No orders yet", "Your placed orders will appear here.") }
        }
        items(state.orders) { order ->
            Surface(shape = RoundedCornerShape(16.dp), color = Color.White, shadowElevation = 2.dp) {
                Column(Modifier.fillMaxWidth().padding(16.dp)) {
                    Row { Text(order.id, fontWeight = FontWeight.Bold, modifier=Modifier.weight(1f)); Text(money(order.total), fontWeight=FontWeight.Bold) }
                    Text(order.storeName)
                    Text(
                        order.status,
                        color = when (order.status) {
                            "Delivered" -> GoodGreen
                            "Cancelled" -> Color(0xFFB3261E)
                            else -> AyooPink
                        },
                        fontWeight = FontWeight.SemiBold
                    )
                    Text(order.eta, color = MidGray, fontSize = 12.sp)
                    order.cancellationReason?.let { Text("Reason: $it", color = Color(0xFFB3261E), fontSize = 12.sp, fontWeight = FontWeight.Medium) }
                    if (order.deliveryAddress.isNotBlank()) {
                        Text(order.deliveryAddress, color = MidGray, fontSize = 11.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                    Spacer(Modifier.height(8.dp))
                    OutlinedButton(onClick = { state.navigate(Screen.OrderDetail(order.id)) }, modifier = Modifier.fillMaxWidth()) { Text("View order details", color = AyooPink) }
                    if (order.status in listOf("Rider assigned", "Picked up", "On the way")) {
                        Spacer(Modifier.height(10.dp))
                        OutlinedButton(
                            onClick = { state.navigate(Screen.TrackOrder(order.id)) },
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Icon(Icons.Filled.Map, null, tint = AyooPink)
                            Spacer(Modifier.width(8.dp))
                            Text("Track rider", color = AyooPink)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun AccountScreen(state: AyooState) {
    val user = state.currentUser
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        if (state.isLoggedIn) state.refreshCustomerData()
    }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item { TextButton(onClick={state.navigate(Screen.Wallet)}){Icon(Icons.Filled.AccountBalanceWallet,null);Spacer(Modifier.width(8.dp));Text("AYOO Pay")} }
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                AyooProfilePhoto(user?.profilePhoto, 72.dp)
                Spacer(Modifier.width(14.dp))
                Column {
                    Text(user?.name ?: "Guest Customer", fontSize=21.sp, fontWeight=FontWeight.Bold)
                    Text(user?.email ?: user?.phone ?: "Not signed in", color=MidGray)
                }
            }
        }
        item {
            AccountSection("Delivery address", state.defaultAddress) {
                state.navigate(Screen.Addresses)
            }
        }
        item { AccountAction("Saved addresses", Icons.Filled.LocationOn) { state.navigate(Screen.Addresses) } }
        item { AccountAction("Personal info", Icons.Filled.Person) { state.navigate(Screen.EditProfile) } }
        item { AccountAction("Favorites", Icons.Filled.Favorite) { state.navigate(Screen.Favorites) } }
        item { AccountAction("My orders", Icons.Filled.MenuBook) { state.navigate(Screen.Orders) } }
        item { AccountAction("Nearby stores", Icons.Filled.Map) { state.navigate(Screen.Nearby) } }
        if (!state.isLoggedIn) {
            item {
                Button(
                    onClick = { state.navigate(Screen.Login, rememberCurrent = false) },
                    modifier=Modifier.fillMaxWidth(),
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text("Log in / Create account") }
            }
        }
    }
}

@Composable
private fun AccountSection(title: String, body: String, onEdit: () -> Unit) {
    Surface(shape = RoundedCornerShape(16.dp), color = Color.White, shadowElevation = 2.dp) {
        Column(Modifier.fillMaxWidth().padding(16.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(title, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                Text(
                    text = "Edit",
                    color = AyooPink,
                    fontSize = 12.sp,
                    fontWeight = FontWeight.SemiBold,
                    modifier = Modifier
                        .clip(RoundedCornerShape(8.dp))
                        .clickable(onClick = onEdit)
                        .padding(horizontal = 8.dp, vertical = 6.dp)
                )
            }
            Spacer(Modifier.height(6.dp))
            Text(body, color = MidGray)
        }
    }
}

@Composable
private fun AccountAction(title: String, icon: ImageVector, onClick: () -> Unit) {
    Surface(modifier=Modifier.fillMaxWidth().clickable(onClick=onClick), shape=RoundedCornerShape(14.dp), color=SoftGray) {
        Row(Modifier.padding(14.dp), verticalAlignment=Alignment.CenterVertically) { Icon(icon,null,tint=AyooPink); Spacer(Modifier.width(12.dp)); Text(title,modifier=Modifier.weight(1f),fontWeight=FontWeight.SemiBold); Icon(Icons.Filled.KeyboardArrowRight,null,tint=MidGray) }
    }
}

@Composable
private fun EmptyState(title: String, subtitle: String) {
    Box(Modifier.fillMaxSize().padding(32.dp), contentAlignment = Alignment.Center) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) { Text("🛍️", fontSize=54.sp); Spacer(Modifier.height(12.dp)); Text(title,fontWeight=FontWeight.Bold,fontSize=20.sp,textAlign=TextAlign.Center); Text(subtitle,color=MidGray,textAlign=TextAlign.Center) }
    }
}

private fun money(amount: Double): String {
    val nf = NumberFormat.getCurrencyInstance(Locale("en", "PH"))
    nf.maximumFractionDigits = if (amount % 1.0 == 0.0) 0 else 2
    return nf.format(amount)
}
