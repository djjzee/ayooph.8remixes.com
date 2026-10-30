package com.jcdevstudio.ayoocustomerapp.ui

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import androidx.compose.runtime.collectAsState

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
import android.os.Bundle
import androidx.compose.foundation.Image
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.ime
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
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
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.ui.text.input.KeyboardType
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
import androidx.compose.material.icons.filled.KeyboardArrowLeft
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
import androidx.compose.material.icons.filled.Restaurant
import androidx.compose.material.icons.filled.LocalPharmacy
import androidx.compose.material.icons.filled.DeliveryDining
import androidx.compose.material.icons.filled.Email
import androidx.compose.material.icons.filled.Lock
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
import com.jcdevstudio.ayoocustomerapp.core.network.HomeSlide
import com.jcdevstudio.ayoocustomerapp.core.network.HomePayload
import com.jcdevstudio.ayoocustomerapp.core.network.GeoPoint as ApiGeoPoint
import com.jcdevstudio.ayoocustomerapp.data.session.SessionManager
import com.jcdevstudio.ayoocustomerapp.core.network.GoogleEnrollment
import com.jcdevstudio.ayoocustomerapp.data.DemoData
import com.google.android.gms.maps.CameraUpdateFactory
import com.google.android.gms.maps.MapView as GoogleMapView
import com.google.android.gms.maps.model.BitmapDescriptorFactory
import com.google.android.gms.maps.model.LatLng
import com.google.android.gms.maps.model.LatLngBounds
import com.google.android.gms.maps.model.MarkerOptions
import com.google.android.gms.maps.model.PolylineOptions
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
    data object CustomPabili : Screen
    data object Pharmacy : Screen
    data object PharmacyOrder : Screen
    data object Mart : Screen
    data object Orders : Screen
    data object News : Screen
    data object NotificationHistory : Screen
    data object NotificationSettings : Screen
    data class NewsDetail(val id: Long) : Screen
    data class OrderChat(val orderNo: String) : Screen
    data class PaymentDetail(val orderNo: String) : Screen
    data class PushTest(val title: String, val message: String) : Screen
    data object VendorDirectory : Screen
    data object LimitedDeals : Screen
    data object Addresses : Screen
    data object Favorites : Screen
    data object EditProfile : Screen
    data object CodVerification : Screen
    data class OrderDetail(val orderNo: String) : Screen
    data class TrackOrder(val orderNo: String) : Screen
    data class TrackPabili(val id: Long) : Screen
    data class TrackPharmacy(val id: Long) : Screen
    data class StoreDetail(val storeId: String) : Screen
}

internal class AyooState(context: Context) {
    private suspend fun prepareCustomerPayment(method: String) {
        if(method == "cod" && session.token.isNullOrBlank()) throw IllegalStateException("Log in and verify your identity to use COD.")
    }
    var screen by mutableStateOf<Screen>(Screen.Splash)
    private val history = mutableListOf<Screen>()
    val cart = mutableStateListOf<CartLine>()
    var cancelledCartRecovery by mutableStateOf<org.json.JSONObject?>(null)
    private var recoveryLoading = false
    private val cartPrefs = context.applicationContext.getSharedPreferences("ayoo_guest_cart", Context.MODE_PRIVATE)
    private var authReturnScreen: Screen? = null
    val orders = mutableStateListOf<OrderSummary>()
    val addresses = mutableStateListOf<CustomerAddress>()
    private val favoritePrefs = context.applicationContext.getSharedPreferences("ayoo_catalog_favorites",Context.MODE_PRIVATE)
    val favoriteStoreIds = mutableStateListOf<String>().apply { addAll(favoritePrefs.getStringSet("stores",emptySet()).orEmpty()) }
    val favoriteProductIds = mutableStateListOf<String>().apply { addAll(favoritePrefs.getStringSet("products",emptySet()).orEmpty()) }
    val recentSearches = mutableStateListOf<String>()
    private val appContext = context.applicationContext
    private val homeContentPrefs = appContext.getSharedPreferences("ayoo_home_content_cache", Context.MODE_PRIVATE)
    private val homePayloadCacheFile = java.io.File(appContext.filesDir, "home_compact_cache.json")
    val stores = mutableStateListOf<Store>()
    val catalogSearchStores = mutableStateListOf<Store>()
    var catalogSearchLoadedQuery by mutableStateOf("")
    var catalogSearchLoading by mutableStateOf(false)
    private var activeCatalogSearchQuery = ""
    val homeCategories = mutableStateListOf<HomeCategory>().apply {
        addAll(listOf(
            HomeCategory("food","Food","🍽️"),
            HomeCategory("mart","Mart","🛒"),
            HomeCategory("pharmacy","Pharmacy","💊"),
            HomeCategory("pabili","Pabili","📦")
        ))
    }
    val limitedDeals = mutableStateListOf<HomeDeal>()
    val homeSlides = mutableStateListOf<HomeSlide>()
    var homeSlideIntervalMs by mutableStateOf(6000L)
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
    var homeHeaderSearchVisible by mutableStateOf(false)
    var homeSearchDraft by mutableStateOf("")
    var searchQuerySeed by mutableStateOf("")
    var customerDataLoading by mutableStateOf(false)
    var customerDataError by mutableStateOf<String?>(null)
    var orderSubmitting by mutableStateOf(false)
    var productToConfigure by mutableStateOf<Product?>(null)
    var pendingCartLine by mutableStateOf<CartLine?>(null)

    init {
        restoreCart()
    }

    val isLoggedIn: Boolean get() = session.isLoggedIn

    fun navigate(target: Screen, rememberCurrent: Boolean = true) {
        if (rememberCurrent && screen !is Screen.Splash && screen !is Screen.Login && screen !is Screen.Register) {
            history.add(screen)
        }
        screen = target
    }

    fun requestAuthentication(returnTo: Screen) {
        authReturnScreen = returnTo
        navigate(Screen.Login, rememberCurrent = false)
    }

    private fun destinationAfterAuthentication(): Screen {
        val destination = authReturnScreen ?: if (cart.isNotEmpty()) Screen.Cart else Screen.Home
        authReturnScreen = null
        return destination
    }

    fun back() {
        screen = if (history.isNotEmpty()) history.removeAt(history.lastIndex) else Screen.Home
    }

    val branchStores = mutableStateListOf<Store>()
    val pabiliStores = mutableStateListOf<Store>()
    var pabiliLoading by mutableStateOf(false)
    var pabiliMessage by mutableStateOf("")
    var pabiliDeliveryKm by mutableStateOf(7.0)
    var pabiliPickupKm by mutableStateOf(3.0)
    var customPabiliStoreName by mutableStateOf("")
    var customPabiliPickupLatitude by mutableStateOf<Double?>(null)
    var customPabiliPickupLongitude by mutableStateOf<Double?>(null)
    var customPabiliItems by mutableStateOf("")
    var customPabiliPrescription by mutableStateOf(false)
    var preferredPharmacyId by mutableStateOf<String?>(null)
    var customPabiliDraftRevision by mutableIntStateOf(0)
    fun startCustomPabili(store: Store, items: List<String>) {
        customPabiliPrescription = false
        customPabiliStoreName = listOf(store.name, store.branchName).filter { it.isNotBlank() }.joinToString(" · ")
        customPabiliPickupLatitude = store.latitude
        customPabiliPickupLongitude = store.longitude
        customPabiliItems = items.mapIndexed { index, item -> "${index + 1}. $item" }.joinToString("\n")
        customPabiliDraftRevision++
        navigate(Screen.CustomPabili)
    }
    fun openBlankCustomPabili() {
        customPabiliPrescription = false
        customPabiliStoreName="";customPabiliPickupLatitude=null;customPabiliPickupLongitude=null;customPabiliItems=""
        customPabiliDraftRevision++
        navigate(Screen.CustomPabili)
    }
    fun startPrescription(store: Store) {
        if (store.catalogSource) {
            customPabiliPrescription = true
            customPabiliStoreName = listOf(store.name, store.branchName).filter { it.isNotBlank() }.joinToString(" · ")
            customPabiliPickupLatitude = store.latitude
            customPabiliPickupLongitude = store.longitude
            customPabiliItems = ""
            customPabiliDraftRevision++
            navigate(Screen.CustomPabili)
        } else {
            preferredPharmacyId = store.id
            navigate(Screen.PharmacyOrder)
        }
    }
    suspend fun refreshPabiliCatalog() {
        if(pabiliLoading)return
        val lat=defaultLatitude;val lng=defaultLongitude
        pabiliLoading=true
        try {
            val payload=AyooApiClient.loadHome(session.token,lat,lng,pabili=true,forceRefresh=true)
            if(lat==defaultLatitude&&lng==defaultLongitude){pabiliStores.clear();pabiliStores.addAll(payload.stores);pabiliMessage=payload.catalogMessage;pabiliDeliveryKm=payload.catalogDeliveryKm;pabiliPickupKm=payload.catalogPickupKm}
        } catch(e:Exception){pabiliMessage=e.message?:"Pabili stores are temporarily unavailable."}
        finally{pabiliLoading=false}
        if(lat!=defaultLatitude||lng!=defaultLongitude)refreshPabiliCatalog()
    }
    suspend fun recheckBranchCatalog(id: String): String? {
        val previous=store(id)
        val lat=defaultLatitude;val lng=defaultLongitude
        return try {
            val payload=AyooApiClient.loadHome(session.token,lat,lng,pabili=previous.catalogSource,forceRefresh=true,storeId=if(previous.catalogSource)null else id)
            if(lat!=defaultLatitude||lng!=defaultLongitude)return "Delivery address changed. Retry to check this branch again."
            if(previous.catalogSource){pabiliStores.clear();pabiliStores.addAll(payload.stores)}
            val current=payload.stores.firstOrNull{it.id==id}
            if(!previous.catalogSource && current!=null) {
                fun replaceIn(list: MutableList<Store>) { val index=list.indexOfFirst { it.id==id }; if(index>=0) list[index]=current }
                replaceIn(branchStores);replaceIn(stores)
            }
            when {
                current==null -> "This branch is unavailable near your delivery address."
                previous.catalogSource -> null // Assisted stores may still accept a custom item list when their catalog is empty.
                !current.branchEligible || !current.isOpen -> current.branchMessage.ifBlank { current.orderingUnavailableLabel }.let { message -> if(message=="Sorry! Walang available AYOO Rider na kayang mag-pickup sa store na ito sa ngayon. Subukan muli mamaya.") "Riders Unavailable\n$message" else message }
                else -> null
            }
        } catch(e:Exception){e.message?:"Could not verify branch and rider availability. Please retry."}
    }
    fun clearCart(){cart.clear();persistCart()}
    fun selectBranch(store: Store) {
        cart.clear();persistCart()
        navigate(Screen.StoreDetail(store.id))
    }
    fun store(id: String): Store = (catalogSearchStores + pabiliStores + branchStores + stores).firstOrNull { it.id == id } ?: Store(id,"Store unavailable",StoreType.FOOD,"","",0.0,"🛍️",emptyList(),emptyList(),isOpen=false)

    fun cartCount(): Int = cart.sumOf { it.quantity }
    fun subtotal(): Double = cart.sumOf { it.product.price * it.quantity }

    private fun persistCart() {
        val rows = org.json.JSONArray()
        cart.forEach { line ->
            val product = line.product
            rows.put(org.json.JSONObject()
                .put("id", product.id).put("store_id", product.storeId).put("name", product.name)
                .put("description", product.description).put("price", product.price).put("emoji", product.emoji)
                .put("category", product.category).put("regular_price", product.regularPrice)
                .put("promo_price", product.promoPrice ?: org.json.JSONObject.NULL)
                .put("stock_quantity", product.stockQuantity ?: org.json.JSONObject.NULL)
                .put("is_available", product.isAvailable).put("image_url", product.imageUrl ?: org.json.JSONObject.NULL)
                .put("is_popular", product.isPopular).put("product_type", product.productType)
                .put("service_type", product.serviceType).put("catalog_version", product.catalogVersion)
                .put("requires_configuration", product.requiresConfiguration).put("sale_unit", product.saleUnit)
                .put("quantity", line.quantity).put("variant_id", line.variantId ?: org.json.JSONObject.NULL)
                .put("modifier_selections", line.modifierSelectionsJson).put("bundle_selections", line.bundleSelectionsJson)
                .put("line_catalog_version", line.catalogVersion ?: org.json.JSONObject.NULL)
                .put("configuration_summary", line.configurationSummary))
        }
        cartPrefs.edit().putString("lines", rows.toString()).apply()
    }

    private fun restoreCart() {
        runCatching {
            val rows = org.json.JSONArray(cartPrefs.getString("lines", "[]") ?: "[]")
            for (index in 0 until rows.length()) {
                val row = rows.getJSONObject(index)
                val product = Product(
                    id = row.getString("id"), storeId = row.getString("store_id"), name = row.getString("name"),
                    description = row.optString("description"), price = row.optDouble("price"), emoji = row.optString("emoji", "🛍️"),
                    category = row.optString("category", "All"), regularPrice = row.optDouble("regular_price", row.optDouble("price")),
                    promoPrice = if (row.isNull("promo_price")) null else row.optDouble("promo_price"),
                    stockQuantity = if (row.isNull("stock_quantity")) null else row.optInt("stock_quantity"),
                    isAvailable = row.optBoolean("is_available", true), imageUrl = if (row.isNull("image_url")) null else row.optString("image_url"),
                    isPopular = row.optBoolean("is_popular"), productType = row.optString("product_type", "simple"),
                    serviceType = row.optString("service_type", "food"), catalogVersion = row.optInt("catalog_version", 1),
                    requiresConfiguration = row.optBoolean("requires_configuration"), saleUnit = row.optString("sale_unit", "piece")
                )
                cart.add(CartLine(
                    product = product, quantity = row.optInt("quantity", 1).coerceAtLeast(1),
                    variantId = if (row.isNull("variant_id")) null else row.optLong("variant_id"),
                    modifierSelectionsJson = row.optString("modifier_selections", "[]"),
                    bundleSelectionsJson = row.optString("bundle_selections", "[]"),
                    catalogVersion = if (row.isNull("line_catalog_version")) null else row.optInt("line_catalog_version"),
                    configurationSummary = row.optString("configuration_summary")
                ))
            }
        }.onFailure {
            cart.clear()
            cartPrefs.edit().remove("lines").apply()
        }
    }

    fun canAddProduct(product: Product): Boolean {
        val productStore = store(product.storeId)
        val currentProduct = productStore.products.firstOrNull { it.id == product.id } ?: product
        return productStore.displayIsOpen &&
            (productStore.brandSlug == null || productStore.branchEligible) &&
            currentProduct.isAvailable &&
            (currentProduct.stockQuantity == null || currentProduct.stockQuantity > 0)
    }

    fun add(product: Product) {
        val productStore = store(product.storeId)
        val currentProduct = productStore.products.firstOrNull { it.id == product.id } ?: product
        if (!canAddProduct(currentProduct)) return
        if(currentProduct.requiresConfiguration){productToConfigure=currentProduct;return}
        if (cart.isNotEmpty() && cart.first().product.storeId != currentProduct.storeId) {
            pendingCartLine=CartLine(currentProduct,1)
            return
        }
        val idx = cart.indexOfFirst { it.product.id == currentProduct.id }
        if (idx >= 0) cart[idx] = cart[idx].copy(quantity = cart[idx].quantity + 1)
        else cart.add(CartLine(currentProduct, 1))
        persistCart()
    }

    fun addConfigured(line: CartLine) {
        if (!canAddProduct(line.product)) return
        if(cart.isNotEmpty()&&cart.first().product.storeId!=line.product.storeId){pendingCartLine=line;productToConfigure=null;return}
        cart.add(line);productToConfigure=null;persistCart()
    }

    fun addCustomBrandItem(store: Store, name: String, estimatedUnitPrice: Double, quantity: Int) {
        val cleanName=name.trim().take(180)
        val cleanPrice=estimatedUnitPrice.coerceIn(0.01,1000000.0)
        val cleanQuantity=quantity.coerceIn(1,99)
        if(cleanName.isBlank() || !store.displayIsOpen)return
        val product=Product(
            id="custom:${java.util.UUID.randomUUID()}",
            storeId=store.id,
            name=cleanName,
            description="Customer requested item · Estimated price",
            price=cleanPrice,
            emoji="🛍️",
            category="Custom item",
            regularPrice=cleanPrice,
            isAvailable=true,
            productType="custom_estimate",
            serviceType="pabili"
        )
        if(cart.isNotEmpty()&&cart.first().product.storeId!=store.id){pendingCartLine=CartLine(product,cleanQuantity);return}
        cart.add(CartLine(product,cleanQuantity))
        persistCart()
    }
    fun confirmCartSwitch() {
        val line=pendingCartLine?:return
        cart.clear()
        cart.add(line)
        pendingCartLine=null
        persistCart()
    }

    fun decrement(product: Product) {
        val idx = cart.indexOfFirst { it.product.id == product.id }
        if (idx < 0) return
        val line = cart[idx]
        if (line.quantity <= 1) cart.removeAt(idx) else cart[idx] = line.copy(quantity = line.quantity - 1)
        persistCart()
    }
    fun increment(line: CartLine){val idx=cart.indexOf(line);if(idx>=0){cart[idx]=line.copy(quantity=line.quantity+1);persistCart()}}
    fun decrementLine(line: CartLine){val idx=cart.indexOf(line);if(idx<0)return;if(line.quantity<=1)cart.removeAt(idx)else cart[idx]=line.copy(quantity=line.quantity-1);persistCart()}

    suspend fun refreshHome(force: Boolean = false) {
        if (homeLoading || (homeLoadedOnce && !force)) return
        val requestedLatitude = defaultLatitude
        val requestedLongitude = defaultLongitude
        homeLoading = true
        homeError = null
        try {
            if(stores.isEmpty() && homePayloadCacheFile.isFile) {
                runCatching { AyooApiClient.parseCachedHome(homePayloadCacheFile.readText()) }.getOrNull()?.let { applyHomePayload(it) }
            }
            val payload = AyooApiClient.loadHome(session.token, requestedLatitude, requestedLongitude, forceRefresh=force, cacheWriter={ raw ->
                runCatching {
                    val temporary=java.io.File(homePayloadCacheFile.parentFile,homePayloadCacheFile.name+".tmp")
                    temporary.writeText(raw)
                    if(!temporary.renameTo(homePayloadCacheFile)) { homePayloadCacheFile.writeText(raw);temporary.delete() }
                }
            })
            if(requestedLatitude==defaultLatitude&&requestedLongitude==defaultLongitude) {
                applyHomePayload(payload)
                if(cart.any { line -> (branchStores+pabiliStores).none { it.id==line.product.storeId } })refreshPabiliCatalog()
            }
        } catch (e: Exception) {
            // A temporary refresh failure must not blank a usable cached Home.
            homeError = if(stores.isEmpty()) e.message ?: "Could not connect to AYOO server." else null
        } finally {
            homeLoading = false
        }
        if (requestedLatitude != defaultLatitude || requestedLongitude != defaultLongitude) refreshHome(true)
    }

    suspend fun searchAvailableCatalog(rawQuery: String) {
        val query=rawQuery.trim()
        activeCatalogSearchQuery=query
        if(query.isBlank()){
            catalogSearchStores.clear()
            catalogSearchLoadedQuery=""
            catalogSearchLoading=false
            return
        }
        catalogSearchLoading=true
        try {
            val payload=AyooApiClient.loadHome(session.token,defaultLatitude,defaultLongitude,forceRefresh=true,searchQuery=query)
            if(activeCatalogSearchQuery==query){
                catalogSearchStores.clear()
                catalogSearchStores.addAll(payload.stores)
                catalogSearchLoadedQuery=query
            }
        } catch (_: Exception) {
            if(activeCatalogSearchQuery==query)catalogSearchLoadedQuery=query
        } finally {
            if(activeCatalogSearchQuery==query)catalogSearchLoading=false
        }
    }

    private fun applyHomePayload(payload: HomePayload) {
        val partnerStores=payload.stores.filter { !it.catalogSource }
        val catalogStores=payload.stores.filter { it.catalogSource }
        stores.clear();branchStores.clear();branchStores.addAll(partnerStores)
        pabiliStores.clear();pabiliStores.addAll(catalogStores)
        stores.addAll(payload.stores.filter { it.brandSlug == null || it.branchRecommended })
        limitedDeals.clear();limitedDeals.addAll(payload.limitedDeals)
        homeSlides.clear();homeSlides.addAll(payload.slides)
        homeSlideIntervalMs=payload.slideIntervalMs
        homeBannerImageUrl=payload.bannerImageUrl
        val cacheEdit=homeContentPrefs.edit()
        if(payload.bannerImageUrl.isNullOrBlank())cacheEdit.remove("banner")else cacheEdit.putString("banner",payload.bannerImageUrl)
        cacheEdit.remove("category_food").remove("category_mart").remove("category_pharmacy").remove("category_pabili").apply()
        homeLoadedOnce=true
    }


    suspend fun refreshBranchHours() {
        if (homeLoading || (branchStores+pabiliStores).none { it.brandSlug != null }) return
        try {
            val updates=AyooApiClient.loadBranchHours()
            var reopened=false
            val refreshed=(branchStores+pabiliStores).map { old ->
                val update=updates[old.id]
                if(update==null) old else {
                    if(update.first==true && old.operatingIsOpen==false) reopened=true
                    if(update.first!=true) old.copy(operatingIsOpen=update.first,operatingLabel=update.second,isOpen=false,branchEligible=false,branchMessage=update.second,products=old.products.map { it.copy(isAvailable=false) })
                    else old.copy(operatingIsOpen=true,operatingLabel=update.second)
                }
            }
            branchStores.clear();branchStores.addAll(refreshed.filter { !it.catalogSource })
            pabiliStores.clear();pabiliStores.addAll(refreshed.filter { it.catalogSource })
            stores.clear();stores.addAll((branchStores+pabiliStores).filter { it.brandSlug==null || it.branchRecommended })
            if(reopened){refreshHome(true);if(pabiliStores.isNotEmpty())refreshPabiliCatalog()}
        } catch (_: Exception) { /* The checkout server always revalidates current opening status. */ }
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
            val localStores=favoritePrefs.getStringSet("stores",emptySet()).orEmpty()
            val localProducts=favoritePrefs.getStringSet("products",emptySet()).orEmpty()
            favoriteStoreIds.clear(); favoriteStoreIds.addAll((extra.favoriteStoreIds+localStores).distinct())
            favoriteProductIds.clear(); favoriteProductIds.addAll((extra.favoriteProductIds+localProducts).distinct())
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

    suspend fun recordStoreVisit(storeId:String) {
        val token=session.token ?: return
        runCatching { AyooApiClient.recordStoreVisit(token,storeId) }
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

    var shoppingPreference by mutableStateOf("ask_first")
    var shoppingAlternatives by mutableStateOf("{}")
    private val shoppingDraft = appContext.getSharedPreferences("ayoo_sp_checkout",Context.MODE_PRIVATE)
    private var shoppingCheckoutHash = shoppingDraft.getString("hash","").orEmpty()
    private var shoppingCheckoutKey = shoppingDraft.getString("key",null)?:java.util.UUID.randomUUID().toString()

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
            val gps = resolveCustomerGps(appContext)
                ?: throw IllegalStateException("Fresh GPS is required. Turn on Location and allow precise location, then try again.")
            AyooApiClient.customerGps = gps
            prepareCustomerPayment(paymentMethod)
            val checkoutHash = cart.toString()+deliveryAddress+paymentMethod+notes+promoCode+tipAmount+shoppingPreference+shoppingAlternatives
            if(checkoutHash != shoppingCheckoutHash) { shoppingCheckoutHash=checkoutHash;shoppingCheckoutKey=java.util.UUID.randomUUID().toString();shoppingDraft.edit().putString("hash",shoppingCheckoutHash).putString("key",shoppingCheckoutKey).apply() }
            val order = AyooApiClient.createOrder(
                token = token,
                cart = cart.toList(),
                deliveryAddress = deliveryAddress,
                deliveryLatitude = gps.latitude,
                deliveryLongitude = gps.longitude,
                paymentMethod = paymentMethod,
                notes = notes,
                promoCode = promoCode,
                tipAmount = tipAmount,
                preapprovedAlternativesJson = shoppingAlternatives,
                replacementPreference = shoppingPreference,
                requestKey = shoppingCheckoutKey
            )
            shoppingCheckoutHash="";shoppingDraft.edit().clear().apply()
            orders.removeAll { it.id == order.id }
            orders.add(0, order)
            // Checkout uses a snapshot of the selected saved address.
            // Do not silently overwrite the customer's default Account address.
            cart.clear()
            persistCart()
            Result.success(order)
        } catch (e: Exception) {
            Result.failure(e)
        } finally {
            orderSubmitting = false
        }
    }

    suspend fun startOnlineOrderPayment(deliveryAddress:String,deliveryLatitude:Double,deliveryLongitude:Double,paymentMethod:String,quotedTotal:Double,requestKey:String):Result<com.jcdevstudio.ayoocustomerapp.core.network.OnlineOrderPayment> {
        val token=session.token?:return Result.failure(IllegalStateException("Please log in before paying."));if(cart.isEmpty())return Result.failure(IllegalStateException("Your cart is empty."));orderSubmitting=true
        return try{
            val gps=resolveCustomerGps(appContext)?:throw IllegalStateException("Fresh GPS is required. Turn on Location and allow precise location, then try again.")
            AyooApiClient.customerGps=gps
            val vendorId=cart.first().product.storeId.toLongOrNull()
            val gpsQuote=AyooApiClient.loadPricingQuote(token,"order",subtotal(),gps.latitude,gps.longitude,vendorId)
            Result.success(AyooApiClient.startOnlineOrderPayment(token,cart.toList(),deliveryAddress,gps.latitude,gps.longitude,paymentMethod,gpsQuote.total,requestKey))
        }catch(e:Exception){Result.failure(e)}finally{orderSubmitting=false}
    }

    suspend fun finishOnlineOrderPayment(reference:String):Result<OrderSummary?> {
        val token=session.token?:return Result.failure(IllegalStateException("Please log in before checking payment."));orderSubmitting=true
        return try{if(!AyooApiClient.checkOnlineOrderPayment(token,reference))Result.success(null) else{val paidOrders=AyooApiClient.loadOrders(token);val newest=paidOrders.firstOrNull();if(newest!=null){orders.removeAll{it.id==newest.id};orders.add(0,newest);cart.clear();persistCart()};Result.success(newest)}}catch(e:Exception){Result.failure(e)}finally{orderSubmitting=false}
    }

    fun isStoreFavorite(storeId: String): Boolean = favoriteStoreIds.contains(storeId)
    fun isProductFavorite(productId: String): Boolean = favoriteProductIds.contains(productId)

    private fun persistCatalogFavorites() {
        favoritePrefs.edit()
            .putStringSet("stores",favoriteStoreIds.toSet())
            .putStringSet("products",favoriteProductIds.toSet())
            .apply()
    }

    suspend fun toggleStoreFavorite(storeId: String): String? {
        val wasFavorite=favoriteStoreIds.remove(storeId)
        if(!wasFavorite)favoriteStoreIds.add(storeId)
        persistCatalogFavorites()
        if(storeId.toLongOrNull()==null){persistCatalogFavorites();return null}
        val token = session.token ?: return null
        return try {
            val favorite = AyooApiClient.toggleFavorite(token, "store", storeId)
            favoriteStoreIds.remove(storeId); if (favorite) favoriteStoreIds.add(storeId)
            persistCatalogFavorites()
            null
        } catch (e: Exception) { e.message ?: "Saved on this phone. Account sync will retry later." }
    }

    suspend fun toggleProductFavorite(productId: String): String? {
        val wasFavorite=favoriteProductIds.remove(productId)
        if(!wasFavorite)favoriteProductIds.add(productId)
        persistCatalogFavorites()
        if(productId.toLongOrNull()==null){persistCatalogFavorites();return null}
        val token = session.token ?: return null
        return try {
            val favorite = AyooApiClient.toggleFavorite(token, "product", productId)
            favoriteProductIds.remove(productId); if (favorite) favoriteProductIds.add(productId)
            persistCatalogFavorites()
            null
        } catch (e: Exception) { e.message ?: "Saved on this phone. Account sync will retry later." }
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

    private val postponedCartRecoveries = mutableSetOf<Long>()
    fun postponeCartRecovery() { cancelledCartRecovery?.optLong("order_id")?.let { postponedCartRecoveries.add(it) }; cancelledCartRecovery=null }
    suspend fun syncCancelledCart(replaceOrderId: Long? = null): String? {
        val token=session.token ?: return null
        if(recoveryLoading)return null
        recoveryLoading=true
        try {
            val rows=AyooApiClient.cartRecoveries(token)
            for(index in 0 until rows.length()) {
                val recovery=rows.getJSONObject(index);val orderId=recovery.getLong("order_id");val marker="recovered_order_$orderId"
                if(cartPrefs.getBoolean(marker,false)){AyooApiClient.acknowledgeCartRecovery(token,orderId);continue}
                if(replaceOrderId!=null && replaceOrderId!=orderId)continue
                if(replaceOrderId==null && orderId in postponedCartRecoveries)continue
                val items=recovery.optJSONArray("items") ?: continue
                val lines=buildList {
                    for(i in 0 until items.length()) {
                        val item=items.getJSONObject(i);if(!item.optBoolean("is_available"))continue
                        val product=Product(id=item.getLong("product_id").toString(),storeId=item.getLong("store_id").toString(),name=item.optString("name"),description="",price=item.optDouble("price"),emoji="🛍️",category="Pabili",imageUrl=item.optString("image_url").takeIf{it.isNotBlank()&&it!="null"},catalogVersion=item.optInt("catalog_version",1))
                        add(CartLine(product,item.optInt("quantity",1).coerceAtLeast(1),item.optLong("variant_id").takeIf{it>0},item.optJSONArray("modifier_selections")?.toString()?:"[]",item.optJSONArray("bundle_selections")?.toString()?:"[]",item.optInt("catalog_version",1),item.optString("configuration_summary")))
                    }
                }
                if(lines.isEmpty())continue
                if(cart.isNotEmpty()&&replaceOrderId==null){cancelledCartRecovery=recovery;return null}
                cart.clear();cart.addAll(lines);persistCart();cartPrefs.edit().putBoolean(marker,true).commit()
                AyooApiClient.acknowledgeCartRecovery(token,orderId);cancelledCartRecovery=null;return null
            }
            cancelledCartRecovery=null
        }catch(e:Exception){return e.message ?: "Unable to restore cancelled items."}finally{recoveryLoading=false}
        return null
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

    suspend fun confirmOrderReceipt(orderNo: String, action: String, rating: Int = 0, reason: String = "", note: String = ""): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.confirmOrderReceipt(token, orderNo, action, rating, reason, note); refreshHome(force = true); refreshCustomerData(); null } catch (e: Exception) { e.message ?: "Unable to save your delivery response." }
    }

    suspend fun reportOrderIssue(orderNo: String, category: String, message: String): String? {
        val token = session.token ?: return "Please log in first."
        return try { AyooApiClient.submitOrderIssue(token, orderNo, category, message); null } catch (e: Exception) { e.message ?: "Unable to submit issue." }
    }

    suspend fun reorder(orderNo: String): Result<Int> {
        val detail = loadOrderDetail(orderNo).getOrElse { return Result.failure(it) }
        refreshHome(force = true)
        cart.clear()
        persistCart()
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
        if(currentUser!=null&&currentUser?.id!=result.user.id){selectedDeliveryAddress=null;defaultAddress="";defaultLatitude=null;defaultLongitude=null;cart.clear();persistCart()}
        addresses.clear();orders.clear();favoriteStoreIds.clear();favoriteProductIds.clear();recentSearches.clear()
        session.save(result);currentUser=result.user;googleEnrollment=null;RegistrationDraft(appContext).write("google_enrollment","")
    }

    suspend fun completeGoogle(code: String,verifier: String): String? {
        return try {
            val result=AyooApiClient.exchangeGoogle(code,verifier)
            if(result.enrollment!=null){googleEnrollment=result.enrollment;RegistrationDraft(appContext).write("google_enrollment",org.json.JSONObject().put("proof",result.enrollment.proof).put("first",result.enrollment.firstName).put("last",result.enrollment.lastName).put("email",result.enrollment.email).toString());navigate(Screen.Register,false)}
            else {val auth=result.auth ?: throw IllegalStateException("Invalid Google response.");acceptCustomerSession(auth);homeLoadedOnce=false;refreshHome(true);refreshCustomerData();navigate(destinationAfterAuthentication(),false)}
            null
        }catch(e:Exception){e.message ?: "Google sign-in failed."}
    }

    suspend fun completeGoogleIdToken(idToken: String): String? {
        return try {
            val result=AyooApiClient.loginWithGoogle(idToken)
            if(result.enrollment!=null){googleEnrollment=result.enrollment;RegistrationDraft(appContext).write("google_enrollment",org.json.JSONObject().put("proof",result.enrollment.proof).put("first",result.enrollment.firstName).put("last",result.enrollment.lastName).put("email",result.enrollment.email).toString());navigate(Screen.Register,false)}
            else {val auth=result.auth ?: throw IllegalStateException("Invalid Google response.");acceptCustomerSession(auth);homeLoadedOnce=false;refreshHome(true);refreshCustomerData();navigate(destinationAfterAuthentication(),false)}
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
            navigate(destinationAfterAuthentication(), rememberCurrent = false)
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
    ): String? {
        return try {
            val result = AyooApiClient.register(name.trim(), email.trim(), phone.trim(), password, address.trim(), latitude, longitude, birthDate, googleEnrollment?.proof)
            acceptCustomerSession(result)
            googleEnrollment=null

            homeLoadedOnce = false
            refreshHome(force = true)
            refreshCustomerData()
            navigate(destinationAfterAuthentication(), rememberCurrent = false)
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
            runCatching { com.jcdevstudio.ayoocustomerapp.notifications.CustomerPush.request(token, "customer/notifications.php", org.json.JSONObject().put("action", "unregister").put("installation_id", com.jcdevstudio.ayoocustomerapp.notifications.CustomerPush.installation(appContext))) }
            try { CustomerMapPresence.clear(token) } catch (_: Exception) { }
            try { AyooApiClient.logout(token) } catch (_: Exception) { }
        }
        session.clear()
        com.jcdevstudio.ayoocustomerapp.notifications.CustomerPush.clear(appContext)
        currentUser = null
        googleEnrollment=null;RegistrationDraft(appContext).write("google_enrollment","")
        addresses.clear();orders.clear();favoriteStoreIds.clear();favoriteProductIds.clear();recentSearches.clear()
        selectedDeliveryAddress=null;defaultAddress="";defaultLatitude=null;defaultLongitude=null
        cart.clear()
        persistCart()
        history.clear()
        navigate(Screen.Login, rememberCurrent = false)
    }
}

@Composable
fun AyooCustomerApp() {
    val context = LocalContext.current
    val state = remember { AyooState(context) }
    val updateCall by com.jcdevstudio.ayoocustomerapp.calling.CallEngine.view.collectAsState()
    com.jcdevstudio.ayoocustomerapp.core.update.AyooAppUpdates(
        screenSafe = state.screen in setOf(Screen.Home, Screen.Account, Screen.Login) &&
            !updateCall.active && !updateCall.incoming && !updateCall.starting
    )
    val liveLocationUserId=state.currentUser?.id
    val lifecycleOwner=LocalLifecycleOwner.current
    val liveLocationScope=rememberCoroutineScope()
    var appVisible by remember { mutableStateOf(lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.STARTED)) }
    CustomerPushNavigation(state, appVisible)
    val callReturn by com.jcdevstudio.ayoocustomerapp.calling.CallReturnNavigation.pending.collectAsState()
    LaunchedEffect(callReturn, appVisible, state.isLoggedIn) {
        val target=callReturn ?: return@LaunchedEffect
        if(!appVisible)return@LaunchedEffect
        if(state.isLoggedIn && target.token==com.jcdevstudio.ayoocustomerapp.calling.CallApi.token(context) && target.service=="order" && target.bookingId>0) {
            val reference=target.reference?.takeIf { it.isNotBlank() } ?: runCatching { AyooApiClient.orderNumberForCall(target.token!!,target.bookingId) }.getOrNull()
            if(reference!=null && state.isLoggedIn && target.token==com.jcdevstudio.ayoocustomerapp.calling.CallApi.token(context))state.navigate(Screen.OrderDetail(reference), rememberCurrent=false)
        }
        com.jcdevstudio.ayoocustomerapp.calling.CallReturnNavigation.consume(target)
    }
    DisposableEffect(lifecycleOwner,liveLocationUserId) {
        val observer=LifecycleEventObserver { _,event ->
            when(event){
                Lifecycle.Event.ON_START -> appVisible=true
                Lifecycle.Event.ON_STOP -> {
                    appVisible=false
                    state.walletAuthToken?.let { token -> liveLocationScope.launch { runCatching { CustomerMapPresence.clear(token) } } }
                }
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }
    LaunchedEffect(state.defaultLatitude,state.defaultLongitude) { state.refreshHome(true) }
    LaunchedEffect(liveLocationUserId,appVisible) {
        while(liveLocationUserId!=null && state.isLoggedIn && appVisible) {
            val token=state.walletAuthToken
            if(!token.isNullOrBlank()) {
                val gps = runCatching { resolveCustomerPresenceGps(context) }.getOrNull()
                if (gps != null) {
                    AyooApiClient.customerGps=gps
                    if (state.selectedDeliveryAddress == null && state.defaultLatitude == null) {
                        state.defaultLatitude=gps.latitude;state.defaultLongitude=gps.longitude
                        if(state.defaultAddress.isBlank())state.defaultAddress="Current location"
                    }
                    runCatching { CustomerMapPresence.update(token,gps) }
                } else { runCatching { CustomerMapPresence.clear(token) } }
            }
            delay(15_000)
        }
    }
    LaunchedEffect(liveLocationUserId, appVisible) {
        while (liveLocationUserId != null && state.isLoggedIn && appVisible) {
            val token = state.walletAuthToken
            if (!token.isNullOrBlank()) {
                runCatching { AyooApiClient.loadOrders(token) }.onSuccess { latestOrders ->
                    // Push V2 owns alerts and preferences; polling only refreshes displayed order data.
                    state.orders.clear()
                    state.orders.addAll(latestOrders)
                    state.syncCancelledCart()
                }
            }
            delay(5_000)
        }
    }
    LaunchedEffect(appVisible, state.screen) {
        if (appVisible) {
            while (true) {
                val browsing = state.screen == Screen.Home || state.screen == Screen.Search || state.screen == Screen.VendorDirectory || state.screen == Screen.Pabili || state.screen is Screen.StoreDetail
                if (browsing) state.refreshBranchHours()
                delay(60_000)
            }
        }
    }
    LaunchedEffect(GoogleSignInFlow.paymentReturned) {if(GoogleSignInFlow.paymentReturned!=null && state.isLoggedIn)state.navigate(Screen.Cart,false)}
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
    state.cancelledCartRecovery?.let { recovery ->
        AlertDialog(onDismissRequest={state.postponeCartRecovery()},title={Text("Cancelled items ready")},text={Text("Replace your current cart with this cancelled order? Current prices and availability will be checked again.")},confirmButton={TextButton(onClick={liveLocationScope.launch{val error=state.syncCancelledCart(recovery.optLong("order_id"));if(error==null)state.navigate(Screen.Cart)}}){Text("Restore items")}},dismissButton={TextButton(onClick={state.postponeCartRecovery()}){Text("Keep current cart")}})
    }
    state.pendingCartLine?.let { pending ->
        val currentStore=state.cart.firstOrNull()?.product?.storeId?.let(state::store)
        val nextStore=state.store(pending.product.storeId)
        AlertDialog(
            onDismissRequest={state.pendingCartLine=null},
            title={Text("Replace your current cart?")},
            text={Text("Your cart has items from ${currentStore?.name ?: "another store"}. To add ${pending.product.name} from ${nextStore.name}, the current cart must be cleared. The checkout workflows will remain separate.")},
            confirmButton={TextButton(onClick=state::confirmCartSwitch){Text("Clear cart and add")}},
            dismissButton={TextButton(onClick={state.pendingCartLine=null}){Text("Keep current cart")}}
        )
    }

    // Give every route its own fresh composition group. This avoids reusing SlotTable
    // groups when switching between the main Scaffold and the WebView tracking route.
    androidx.compose.runtime.key(currentScreen) {
        when (currentScreen) {
            Screen.Splash -> SplashScreen {
                state.navigate(Screen.Home, rememberCurrent = false)
            }
            Screen.Login -> LoginScreen(state)
            Screen.Register -> RegisterScreen(state)
            Screen.Home -> MainShell(state) { HomeScreen(state) }
            Screen.Search -> MainShell(state) { SearchScreen(state) }
            Screen.ForYou -> MainShell(state) { ForYouScreen(state) }
            Screen.Cart -> MainShell(state) { CartScreen(state) }
            Screen.MyFind -> MainShell(state) { MyFindScreen(state) }
            Screen.Wallet -> DetailShell(state,"AYOO Pay") { CustomerWalletScreen(state) }
            Screen.Account -> DetailShell(state,"My Account") { AccountScreen(state) }
            Screen.News -> CustomerPushShell(state, "News & Promotions") { CustomerNewsScreen(state) }
            Screen.NotificationHistory -> CustomerPushShell(state, "Notifications") { CustomerNotificationHistory(state) }
            Screen.NotificationSettings -> CustomerPushShell(state, "Notification settings") { CustomerNotificationSettings(state) }
            is Screen.NewsDetail -> CustomerPushShell(state, "News & Promotions") { CustomerNewsDetail(state, currentScreen.id) }
            is Screen.OrderChat -> CustomerOrderChatScreen(state, currentScreen.orderNo, "Your AYOO rider", state::back)
            is Screen.PaymentDetail -> CustomerPushShell(state, "Payment details") { CustomerPaymentDetails(state, currentScreen.orderNo) }
            is Screen.PushTest -> CustomerPushShell(state, "Test notification") { Column(Modifier.padding(20.dp)) { Text(currentScreen.title); Text(currentScreen.message) } }
            Screen.Pabili -> DetailShell(state, "Pabili") { PabiliCatalogScreen(state) }
            Screen.CustomPabili -> DetailShell(state, if(state.customPabiliPrescription) "Prescription" else "Custom Pabili") { PabiliStage3Screen(state) }
            Screen.Pharmacy -> DetailShell(state, "Pharmacy") { PharmacyScreen(state) }
            Screen.PharmacyOrder -> DetailShell(state, "Prescription") { PharmacyStage4Screen(state) }
            Screen.Mart -> DetailShell(state, "Mart") { MartStoresScreen(state) }
            Screen.Orders -> DetailShell(state, "My orders") { OrdersScreen(state) }
            Screen.VendorDirectory -> DetailShell(state, "All vendors") { VendorDirectoryScreen(state) }
            Screen.LimitedDeals -> DetailShell(state, "Limited deals") { LimitedDealsScreen(state) }
            Screen.Addresses -> DetailShell(state, "Saved addresses") { CustomerAddressesScreen(state) }
            Screen.Favorites -> DetailShell(state, "Favorites") { CustomerFavoritesScreen(state) }
            Screen.EditProfile -> DetailShell(state, "Personal info") { CustomerEditProfileScreen(state) }
            Screen.CodVerification -> DetailShell(state, "COD verification") { CustomerCodVerificationScreen(state) }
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
    state.productToConfigure?.let { product -> UniversalProductDialog(product=product,onDismiss={state.productToConfigure=null},onAdd=state::addConfigured) }
}

@Composable
private fun LoginScreen(state: AyooState) {
    var identifier by remember {mutableStateOf("")}
    var password by remember {mutableStateOf("")}
    var visible by remember {mutableStateOf(false)}
    var error by remember {mutableStateOf<String?>(null)}
    var busy by remember {mutableStateOf(false)}
    val scope=rememberCoroutineScope()
    val passwordFocus=remember{FocusRequester()}
    val scroll=rememberScrollState()
    fun submit(){if(!busy){busy=true;scope.launch{error=state.login(identifier,password);busy=false}}}
    Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color(0xFFFF00A8),Color(0xFFB415D4))))) {
        Box(Modifier.align(Alignment.TopEnd).offset(x=82.dp,y=80.dp).size(190.dp).background(Color.White.copy(alpha=.08f),CircleShape))
        Box(Modifier.align(Alignment.BottomStart).offset(x=(-88).dp,y=105.dp).size(240.dp).background(Color.White.copy(alpha=.10f),CircleShape))
        androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize().safeDrawingPadding().imePadding()) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(scroll).heightIn(min = maxHeight).padding(horizontal = 22.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.SpaceBetween
        ) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            Spacer(Modifier.height(44.dp))
            Image(painterResource(R.drawable.ayoo_login_brand),"AYOO",Modifier.size(170.dp),contentScale=ContentScale.Fit)
            Spacer(Modifier.height(42.dp))
            Card(
                Modifier.fillMaxWidth().widthIn(max=460.dp),
                shape=RoundedCornerShape(28.dp),
                colors=CardDefaults.cardColors(containerColor=Color(0xFFFFFBFE)),
                elevation=CardDefaults.cardElevation(8.dp)
            ) {
                Column(Modifier.padding(horizontal=22.dp,vertical=26.dp),verticalArrangement=Arrangement.spacedBy(14.dp),horizontalAlignment=Alignment.CenterHorizontally) {
                    GoogleContinueButton(state)
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                        Divider(Modifier.weight(1f),color=Color(0xFFE0DCE3));Text("or",Modifier.padding(horizontal=14.dp),color=MidGray);Divider(Modifier.weight(1f),color=Color(0xFFE0DCE3))
                    }
                    OutlinedTextField(
                        identifier,{identifier=it;error=null;state.googleError=null},
                        placeholder={Text("Email or mobile number")},leadingIcon={Icon(Icons.Filled.Email,null,tint=MidGray)},
                        modifier=Modifier.fillMaxWidth(),singleLine=true,shape=RoundedCornerShape(16.dp),
                        keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Email,imeAction=ImeAction.Next),
                        keyboardActions=KeyboardActions(onNext={passwordFocus.requestFocus()}),
                        colors=customerLoginFieldColors()
                    )
                    OutlinedTextField(
                        password,{password=it;error=null;state.googleError=null},
                        placeholder={Text("Password")},leadingIcon={Icon(Icons.Filled.Lock,null,tint=MidGray)},
                        modifier=Modifier.fillMaxWidth().focusRequester(passwordFocus),singleLine=true,
                        visualTransformation=if(visible)androidx.compose.ui.text.input.VisualTransformation.None else PasswordVisualTransformation(),
                        trailingIcon={IconButton(onClick={visible=!visible}){Icon(if(visible)Icons.Filled.VisibilityOff else Icons.Filled.Visibility,if(visible)"Hide password" else "Show password",tint=MidGray)}},
                        shape=RoundedCornerShape(16.dp),keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Password,imeAction=ImeAction.Done),
                        keyboardActions=KeyboardActions(onDone={submit()}),
                        colors=customerLoginFieldColors()
                    )
                    Button(enabled=!busy,onClick={submit()},modifier=Modifier.fillMaxWidth().height(52.dp),colors=ButtonDefaults.buttonColors(containerColor=AyooPink),shape=RoundedCornerShape(16.dp)){Text(if(busy)"Logging in…" else "Log in",fontWeight=FontWeight.Bold,fontSize=17.sp)}
                    (error?:state.googleError)?.takeIf{it.isNotBlank()}?.let{Text(it,color=Color(0xFFB3261E),fontSize=11.sp,maxLines=2)}
                    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.Center) {
                        Text("New to AYOO? ",color=MidGray,fontSize=14.sp)
                        Text("Create an account",color=AyooPink,fontWeight=FontWeight.Bold,fontSize=14.sp,textDecoration=TextDecoration.Underline,modifier=Modifier.clickable{state.navigate(Screen.Register,false)})
                    }
                    Text("Explore shops first",color=Color(0xFF8723CA),fontWeight=FontWeight.Bold,fontSize=15.sp,modifier=Modifier.clickable{state.navigate(Screen.Home,false)}.padding(8.dp))
                }
            }
            Spacer(Modifier.height(32.dp))
        }
        Text(
            text = "V${com.jcdevstudio.ayoocustomerapp.BuildConfig.VERSION_NAME.substringBefore('-').substringBefore('+')}",
            color = MaterialTheme.colorScheme.onPrimary,
            fontSize = 12.sp,
            modifier = Modifier.padding(bottom = 16.dp)
        )
        }
        }
    }
}

@Composable
private fun customerLoginFieldColors() = OutlinedTextFieldDefaults.colors(
    focusedTextColor = Color(0xFF28242E),
    unfocusedTextColor = Color(0xFF28242E),
    disabledTextColor = Color(0xFF28242E),
    cursorColor = Color(0xFFFF00A8),
    focusedBorderColor = Color(0xFFFF00A8),
    unfocusedBorderColor = Color(0xFFD8D2DC),
    focusedContainerColor = Color.White,
    unfocusedContainerColor = Color.White,
    disabledContainerColor = Color.White,
    focusedPlaceholderColor = Color(0xFF77717D),
    unfocusedPlaceholderColor = Color(0xFF77717D),
    disabledPlaceholderColor = Color(0xFF77717D)
)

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
    var address by rememberDraftState(draft, "address", "")
    var password by rememberDraftState(draft, "password", "")
    var confirmPassword by rememberDraftState(draft, "confirmPassword", "")
    var passwordVisible by remember { mutableStateOf(false) }
    var confirmPasswordVisible by remember { mutableStateOf(false) }
    var latitude by rememberDraftState<Double?>(draft, "latitude", null)
    var longitude by rememberDraftState<Double?>(draft, "longitude", null)
    var showMap by remember { mutableStateOf(false) }
    var showBirthdayPicker by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var loading by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    if (showMap) {
        SyncedAddressDialog(
            initialText = address,
            initialLatitude = latitude,
            initialLongitude = longitude,
            onDismiss = { showMap = false },
            onConfirm = { lat, lng, selectedAddress ->
                address = selectedAddress
                latitude = lat
                longitude = lng
                showMap = false
                error = null
            }
        )
    }

    if (showBirthdayPicker) {
        BirthdayPickerDialog(
            initialValue = birthDate,
            onDismiss = { showBirthdayPicker = false },
            onConfirm = { selected ->
                birthDate = selected
                error = null
                showBirthdayPicker = false
            }
        )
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
            item { BirthdayRegistrationField(birthDate, onClick = { showBirthdayPicker = true }) }
            if(state.googleEnrollment==null) item {
                OutlinedTextField(
                    password,{password=it;error=null},label={Text("Password")},singleLine=true,
                    visualTransformation=if(passwordVisible) androidx.compose.ui.text.input.VisualTransformation.None else PasswordVisualTransformation(),
                    trailingIcon={IconButton(onClick={passwordVisible=!passwordVisible}){Icon(if(passwordVisible)Icons.Filled.VisibilityOff else Icons.Filled.Visibility,if(passwordVisible)"Hide password" else "Show password",tint=MidGray)}},
                    modifier=Modifier.fillMaxWidth()
                )
                Spacer(Modifier.height(8.dp))
                OutlinedTextField(
                    confirmPassword,{confirmPassword=it;error=null},label={Text("Re-enter password")},singleLine=true,
                    visualTransformation=if(confirmPasswordVisible) androidx.compose.ui.text.input.VisualTransformation.None else PasswordVisualTransformation(),
                    trailingIcon={IconButton(onClick={confirmPasswordVisible=!confirmPasswordVisible}){Icon(if(confirmPasswordVisible)Icons.Filled.VisibilityOff else Icons.Filled.Visibility,if(confirmPasswordVisible)"Hide password" else "Show password",tint=MidGray)}},
                    modifier=Modifier.fillMaxWidth()
                )
                val strength=listOf(password.length>=8,password.any{it.isUpperCase()},password.any{it.isDigit()},password.any{!it.isLetterOrDigit()}).count{it}
                if(password.isNotEmpty()){LinearProgressIndicator(progress=strength/4f,modifier=Modifier.fillMaxWidth().padding(top=8.dp),color=if(strength>=3)GoodGreen else AyooPink);Text(if(strength==4)"Strong password" else if(strength>=2)"Medium password" else "Weak password",fontSize=11.sp,color=MidGray)}
            }
        } else {
            item {
                Text("Delivery address",fontWeight=FontWeight.Bold,fontSize=20.sp)
                Text("Search your address, then move the pin to your exact delivery location.",fontSize=12.sp,color=MidGray)
            }
            item {
                Surface(
                    modifier = Modifier.fillMaxWidth().clickable { showMap = true },
                    shape = RoundedCornerShape(14.dp),
                    color = AyooPink.copy(alpha = .06f)
                ) {
                    Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Filled.LocationOn, null, tint = AyooPink)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text("Address and map pin", color = AyooPink, fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                            Text(
                                address.ifBlank { "Tap to open the full-screen map" },
                                color = if (address.isBlank()) MidGray else Color(0xFF28242E),
                                fontWeight = if (address.isBlank()) FontWeight.Normal else FontWeight.SemiBold,
                                maxLines = 3,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                        Icon(Icons.Filled.KeyboardArrowRight, "Open address map", tint = AyooPink)
                    }
                }
            }
            item {
                Button(
                    onClick = { showMap = true },
                    modifier = Modifier.fillMaxWidth().height(50.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) {
                    Icon(Icons.Filled.Map, null)
                    Spacer(Modifier.width(8.dp))
                    Text(if (latitude == null || longitude == null) "Choose address on map" else "Edit address on map", fontWeight = FontWeight.Bold)
                }
            }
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
                        signupStep==0 && !birthDate.matches(Regex("\\d{4}-\\d{2}-\\d{2}")) -> error = "Choose your birthday."
                        signupStep==0 && state.googleEnrollment==null && password.length < 8 -> error = "Password must be at least 8 characters."
                        signupStep==0 && state.googleEnrollment==null && password != confirmPassword -> error = "Passwords do not match."
                        signupStep==0 -> { signupStep=1; error=null; showMap=true }
                        latitude == null || longitude == null -> error = "Choose your exact delivery location on the map."
                        address.isBlank() -> error = "Enter your delivery address."
                        else -> {
                            loading = true
                            scope.launch {
                                error = state.register(name, email, phone, password, address, latitude!!, longitude!!, birthDate)
                                if(error == null) draft.clear()
                                loading = false
                            }
                        }
                    }
                },
                enabled = !loading,
                modifier = Modifier.fillMaxWidth().height(50.dp),
                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
            ) {
                if (loading) CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.dp, color = Color.White)
                else Text(if(signupStep==0)"Next · Address & map" else "Create account", fontWeight = FontWeight.Bold)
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
private fun BirthdayRegistrationField(value: String, onClick: () -> Unit) {
    val shape = RoundedCornerShape(4.dp)
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .border(1.dp, AyooPink, shape)
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 9.dp)
    ) {
        Text("Birthday", color = AyooPink, fontSize = 12.sp)
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(
                value.takeIf { it.isNotBlank() }?.let(::displayBirthday) ?: "Month, day, year",
                modifier = Modifier.weight(1f),
                color = if (value.isBlank()) MidGray else Color(0xFF28242E),
                fontSize = 16.sp
            )
            Icon(Icons.Default.KeyboardArrowRight, "Choose birthday", tint = MidGray)
        }
    }
}

private fun displayBirthday(value: String): String = try {
    val parts = value.split('-')
    val months = listOf("January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December")
    "${months[parts[1].toInt() - 1]} ${parts[2].toInt()}, ${parts[0]}"
} catch (_: Exception) { value }

@Composable
private fun BirthdayPickerDialog(initialValue: String, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    val pieces = initialValue.split('-')
    var month by remember(initialValue) { mutableStateOf(pieces.getOrNull(1)?.toIntOrNull()?.coerceIn(1, 12) ?: 5) }
    var day by remember(initialValue) { mutableStateOf(pieces.getOrNull(2)?.toIntOrNull()?.coerceIn(1, 31) ?: 11) }
    var year by remember(initialValue) { mutableStateOf(pieces.getOrNull(0)?.toIntOrNull()?.coerceIn(1900, 2013) ?: 2000) }
    val calendar = remember(year, month) { java.util.Calendar.getInstance().apply { set(year, month - 1, 1) } }
    val maxDay = calendar.getActualMaximum(java.util.Calendar.DAY_OF_MONTH)
    val firstDayOffset = (calendar.get(java.util.Calendar.DAY_OF_WEEK) + 5) % 7
    val monthNames = remember { listOf("January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December") }
    val selectedLabel = remember(year, month, day) {
        java.text.SimpleDateFormat("EEE, dd MMM", Locale.US).format(java.util.Calendar.getInstance().apply { set(year, month - 1, day) }.time)
    }
    fun moveMonth(delta: Int) {
        val next = (year * 12 + month - 1 + delta).coerceIn(1900 * 12, 2013 * 12 + 11)
        year = next / 12
        month = next % 12 + 1
    }
    LaunchedEffect(month, year) { if (day > maxDay) day = maxDay }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = {
            Surface(color = AyooPink, shape = RoundedCornerShape(topStart = 22.dp, topEnd = 22.dp), modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.padding(horizontal = 22.dp, vertical = 18.dp)) {
                    Text(year.toString(), color = Color.White.copy(alpha = .82f), fontSize = 14.sp)
                    Text(selectedLabel, color = Color.White, fontSize = 28.sp, fontWeight = FontWeight.SemiBold)
                }
            }
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = { moveMonth(-1) }) { Icon(Icons.Default.KeyboardArrowLeft, "Previous month", tint = AyooPink) }
                    Text("${monthNames[month - 1]} $year", modifier = Modifier.weight(1f), textAlign = TextAlign.Center, fontWeight = FontWeight.Bold, color = Color(0xFF28242E))
                    IconButton(onClick = { moveMonth(1) }) { Icon(Icons.Default.KeyboardArrowRight, "Next month", tint = AyooPink) }
                }
                Row(Modifier.fillMaxWidth()) {
                    listOf("M", "T", "W", "T", "F", "S", "S").forEach { label -> Text(label, modifier = Modifier.weight(1f), textAlign = TextAlign.Center, color = MidGray, fontSize = 12.sp, fontWeight = FontWeight.Bold) }
                }
                repeat(6) { week ->
                    Row(Modifier.fillMaxWidth()) {
                        repeat(7) { weekday ->
                            val number = week * 7 + weekday - firstDayOffset + 1
                            val valid = number in 1..maxDay
                            Box(
                                modifier = Modifier.weight(1f).height(38.dp).clip(CircleShape)
                                    .background(if (valid && number == day) AyooPink else Color.Transparent)
                                    .clickable(enabled = valid) { day = number },
                                contentAlignment = Alignment.Center
                            ) {
                                if (valid) Text(number.toString(), color = if (number == day) Color.White else Color(0xFF28242E), fontWeight = if (number == day) FontWeight.Bold else FontWeight.Normal)
                            }
                        }
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = { onConfirm(String.format(Locale.US, "%04d-%02d-%02d", year, month, day)) }) { Text("OK", color = AyooPink, fontWeight = FontWeight.Bold) } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("CANCEL", color = AyooPink, fontWeight = FontWeight.Bold) } },
        shape = RoundedCornerShape(22.dp),
        containerColor = Color(0xFFFFFBFE)
    )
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
                val routes=listOf(Triple("Home",Screen.Home,Icons.Filled.Home),Triple("For you",Screen.ForYou,Icons.Filled.Favorite),Triple("AYOO Pay",Screen.Wallet,Icons.Filled.AccountBalanceWallet),Triple("My account",Screen.Account,Icons.Filled.Person))
                routes.forEach { (label,target,icon) -> NavigationDrawerItem(label={Text(label,fontWeight=if(state.screen==target)FontWeight.Bold else FontWeight.Medium)},icon={Icon(icon,null,tint=AyooPink)},selected=state.screen==target,onClick={scope.launch{drawer.close()};state.navigate(if(target==Screen.Wallet&&!state.isLoggedIn)Screen.Login else target,rememberCurrent=false)},shape=RoundedCornerShape(18.dp),colors=androidx.compose.material3.NavigationDrawerItemDefaults.colors(selectedContainerColor=Color(0xFFFFDDF4),selectedTextColor=AyooPink,unselectedContainerColor=Color.Transparent),modifier=Modifier.padding(vertical=3.dp)) }
                TextButton(onClick={scope.launch{drawer.close();if(state.isLoggedIn)state.logout() else state.navigate(Screen.Login,false)}}){Icon(Icons.Filled.Logout,null);Spacer(Modifier.width(12.dp));Text(if(state.isLoggedIn)"Log out" else "Log in / Sign up")}
                Spacer(Modifier.height(24.dp))
            }
        }
    }) {
        CompositionLocalProvider(LocalCustomerMenu provides {scope.launch{drawer.open()};Unit}) {
        Scaffold(containerColor=Color(0xFFFFFBFE),topBar={
            CustomerPersistentTopBar(
                state=state,
                onMenu={scope.launch{drawer.open()}},
                onAddress={chooseAddress=true},
                onCart={state.navigate(Screen.Cart)}
            )
        }) { padding -> Box(Modifier.fillMaxSize().padding(padding)){content()} }
        }
    }
}

@Composable
private fun CustomerPersistentTopBar(state:AyooState,onMenu:()->Unit,onAddress:()->Unit,onCart:()->Unit) {
    Row(
        Modifier.fillMaxWidth()
            .background(Brush.horizontalGradient(listOf(Color(0xFFFF00A8),Color(0xFFFF008C))))
            .statusBarsPadding().height(76.dp).padding(horizontal=8.dp),
        verticalAlignment=Alignment.CenterVertically
    ) {
        IconButton(onClick=onMenu,modifier=Modifier.size(52.dp)) {
            Icon(Icons.Filled.Menu,"Open side menu",tint=Color.White,modifier=Modifier.size(36.dp))
        }
        Row(Modifier.weight(1f).fillMaxHeight().clickable(onClick=onAddress).padding(horizontal=7.dp),verticalAlignment=Alignment.CenterVertically) {
            Icon(Icons.Filled.LocationOn,"Change delivery address",tint=Color.White,modifier=Modifier.size(31.dp))
            Spacer(Modifier.width(7.dp))
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.Center) {
                Text("DELIVER TO ⌄",color=Color.White,fontSize=11.sp,fontWeight=FontWeight.Medium,maxLines=1)
                Text(state.defaultAddress.ifBlank{"Choose delivery address"},color=Color.White,fontSize=15.sp,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
            }
        }
        Box(Modifier.width(1.dp).height(48.dp).background(Color.White.copy(alpha=.45f)))
        Row(Modifier.fillMaxHeight().clickable(onClick=onCart).padding(start=12.dp,end=8.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
            androidx.compose.material3.BadgedBox(badge={if(state.cartCount()>0)androidx.compose.material3.Badge(containerColor=Color.White,contentColor=AyooPink){Text(state.cartCount().toString(),fontWeight=FontWeight.Bold)}}) {
                Icon(Icons.Filled.ShoppingCart,"Open cart",tint=Color.White,modifier=Modifier.size(31.dp))
            }
            Column(horizontalAlignment=Alignment.End) {
                Text("${state.cartCount()} item${if(state.cartCount()==1)"" else "s"}",color=Color.White.copy(alpha=.88f),fontSize=10.sp,maxLines=1)
                Text(money(state.subtotal()),color=Color.White,fontSize=15.sp,fontWeight=FontWeight.Black,maxLines=1)
            }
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
                    Row(Modifier.clickable{state.navigate(Screen.Cart)}.padding(horizontal=6.dp,vertical=4.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)) {
                        androidx.compose.material3.BadgedBox(badge={if(state.cartCount()>0)androidx.compose.material3.Badge(containerColor=AyooPink,contentColor=Color.White){Text(state.cartCount().toString(),fontWeight=FontWeight.Bold)}}) {
                            Icon(Icons.Filled.ShoppingCart,"Open cart",tint=AyooPink,modifier=Modifier.size(27.dp))
                        }
                        Column(horizontalAlignment=Alignment.End){Text("${state.cartCount()} item${if(state.cartCount()==1)"" else "s"}",fontSize=9.sp,color=MidGray);Text(money(state.subtotal()),fontSize=12.sp,fontWeight=FontWeight.Bold,color=AyooPink)}
                    }
                }
            }
        }
    ) { innerPadding ->
        Box(Modifier.fillMaxSize().padding(innerPadding)) { content() }
    }
}

@Composable
private fun HomeScreen(state: AyooState) {
    CustomerLocationWelcome()
    val homeScope=rememberCoroutineScope()
    val homeListState=rememberLazyListState()
    LaunchedEffect(Unit) {
        state.refreshHome()
        if (state.isLoggedIn) state.refreshCustomerData()
    }
    LazyColumn(
        modifier = Modifier.fillMaxSize().background(Color(0xFFFFFBFE)),
        state = homeListState,
        contentPadding = PaddingValues(bottom = 24.dp)
    ) {
        item { SearchEntry { state.searchQuerySeed="";state.navigate(Screen.Search) } }
        item { CategoryRow(state) }
        item { HomeBannerSlider(state) }
        if(state.limitedDeals.isNotEmpty()) {
            item { SectionTitle("Limited deals", "See All") { state.navigate(Screen.LimitedDeals) } }
            item {
                LazyRow(contentPadding = PaddingValues(horizontal = 12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(state.limitedDeals, key = { it.productId }) { deal ->
                    Card(onClick = { state.navigate(Screen.StoreDetail(deal.vendorId)) }, modifier = Modifier.width(104.dp), shape = RoundedCornerShape(10.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) {
                        val product=state.stores.firstOrNull{it.id==deal.vendorId}?.products?.firstOrNull{it.id==deal.productId}
                        val available=product!=null&&product.isAvailable&&(product.stockQuantity==null||product.stockQuantity>0)
                        AyooRemoteImage(deal.imageUrl, "🏷️", Modifier.fillMaxWidth().aspectRatio(1f), ContentScale.Crop, maxDecodeSide = 360)
                        Column(Modifier.padding(7.dp)) {
                            Text(deal.productName, fontWeight = FontWeight.Bold, fontSize = 11.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text("₱${String.format("%.2f", deal.promoPrice)}", color = AyooPink, fontWeight = FontWeight.Black, fontSize = 13.sp)
                                    Text("₱${String.format("%.2f", deal.regularPrice)}", color = MidGray, fontSize = 10.sp, textDecoration = TextDecoration.LineThrough)
                                }
                                Surface(onClick={product?.let(state::add)},enabled=available,modifier=Modifier.size(29.dp),shape=CircleShape,color=if(available)AyooPink else Color.LightGray,shadowElevation=1.dp) {
                                    Box(contentAlignment=Alignment.Center){Icon(Icons.Filled.Add,"Add ${deal.productName}",tint=Color.White,modifier=Modifier.size(19.dp))}
                                }
                            }
                        }
                    }
                }
            }
            }
        }
        if(state.homeError!=null) item {Text("Could not refresh shops. Check your connection and try again.",color=MidGray,fontSize=12.sp,modifier=Modifier.padding(16.dp));TextButton(onClick={homeScope.launch{state.refreshHome(true)}}){Text("Retry")} }
        item { SectionTitle("Recommended products", "See All") { state.navigate(Screen.Search) } }
        if(state.homeLoading) item { Box(Modifier.fillMaxWidth().padding(24.dp),contentAlignment=Alignment.Center){CircularProgressIndicator(color=AyooPink)} }
        state.stores.filter { store -> store.products.any { it.isAvailable } }.sortedWith(compareByDescending<Store>{it.isOpen}.thenByDescending{it.rating}).take(7).forEach { store ->
            item {
                Column(Modifier.fillMaxWidth().padding(bottom=7.dp)) {
                    Row(Modifier.fillMaxWidth().padding(horizontal=14.dp,vertical=4.dp),verticalAlignment=Alignment.CenterVertically) {
                        AyooRemoteImage(store.logoUrl?:store.imageUrl,store.emoji,Modifier.size(25.dp).clip(CircleShape),ContentScale.Crop,maxDecodeSide=160)
                        Spacer(Modifier.width(7.dp))
                        Text(store.name,fontWeight=FontWeight.Bold,fontSize=14.sp,modifier=Modifier.weight(1f),maxLines=1,overflow=TextOverflow.Ellipsis)
                        Text("View store",color=AyooPink,fontSize=11.sp,modifier=Modifier.clickable{state.navigate(Screen.StoreDetail(store.id))})
                    }
                    LazyRow(contentPadding=PaddingValues(horizontal=12.dp),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        items(store.products.filter{it.isAvailable},key={"${store.id}-${it.id}"}) { product ->
                            GalleryProductCard(store,product,state,Modifier.width(106.dp))
                        }
                    }
                }
            }
        }
        item { SectionTitle("Explore shops", "See All") { state.navigate(Screen.VendorDirectory) } }
        if(!state.homeLoading&&state.stores.isEmpty()) item { EmptyState("No food stores nearby","Try another delivery address or retry when stores become available.") }
        item {
            LazyRow(contentPadding=PaddingValues(horizontal=12.dp),horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                items(state.stores.sortedWith(compareByDescending<Store>{it.isOpen}.thenByDescending{it.rating}).take(7),key={"explore-${it.id}"}) { store ->
                    ExploreShopCard(store,state,Modifier.width(330.dp))
                }
            }
        }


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
        Modifier.fillMaxWidth().padding(12.dp, 10.dp, 12.dp, 4.dp).height(44.dp).clip(RoundedCornerShape(12.dp)).background(SoftGray).clickable(onClick = onClick).padding(horizontal = 12.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(Icons.Filled.Search, "Search", tint=AyooPink, modifier = Modifier.size(25.dp))
        Spacer(Modifier.width(10.dp))
        Text("what are you looking for?", color = MidGray, modifier = Modifier.weight(1f))
        Icon(Icons.Filled.MoreVert, null, tint = MidGray)
    }
}

@Composable
private fun CategoryRow(state: AyooState) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 7.dp), horizontalArrangement = Arrangement.SpaceEvenly) {
        state.homeCategories.take(4).forEach { category ->
            val target: Screen = when (category.key.lowercase()) {
                "mart" -> Screen.Mart
                "pharmacy" -> Screen.Pharmacy
                "pabili" -> Screen.Pabili
                else -> Screen.Search
            }
            Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(74.dp).clickable { state.navigate(target) }) {
                Surface(shape = RoundedCornerShape(11.dp), color = Color(0xFFFFF3FA), shadowElevation = 1.dp, modifier = Modifier.size(62.dp)) {
                    val iconRes=when(category.key.lowercase()){"mart"->R.drawable.ic_ayoo_mart;"pharmacy"->R.drawable.ic_ayoo_pharmacy;"pabili"->R.drawable.ic_ayoo_pabili;else->R.drawable.ic_ayoo_food}
                    Box(Modifier.fillMaxSize(),contentAlignment=Alignment.Center){Image(painterResource(iconRes),category.label,modifier=Modifier.fillMaxSize().padding(2.dp))}
                }
                Spacer(Modifier.height(3.dp))
                Text(category.label, fontWeight = FontWeight.Medium, fontSize = 11.sp)
            }
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun HomeBannerSlider(state:AyooState) {
    val slides=state.homeSlides
    if(slides.isEmpty()){
        Column(Modifier.fillMaxWidth()) {
            HomeSliderHeader(state,0,0)
            val modifier=Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=4.dp).aspectRatio(3f).clip(RoundedCornerShape(11.dp))
            if(!state.homeBannerImageUrl.isNullOrBlank())AyooRemoteImage(state.homeBannerImageUrl,"AYOO",modifier,ContentScale.Crop)
            else Image(painter=painterResource(R.drawable.ayoo_home_banner),contentDescription="AYOO promo",modifier=modifier,contentScale=ContentScale.Crop)
        }
        return
    }
    val pagerState=rememberPagerState(pageCount={slides.size})
    LaunchedEffect(slides.size,state.homeSlideIntervalMs){
        if(slides.size>1)while(true){delay(state.homeSlideIntervalMs);pagerState.animateScrollToPage((pagerState.currentPage+1)%slides.size)}
    }
    Column(Modifier.fillMaxWidth().padding(bottom=4.dp),horizontalAlignment=Alignment.CenterHorizontally){
        HomeSliderHeader(state,slides.size,pagerState.currentPage)
        HorizontalPager(state=pagerState,contentPadding=PaddingValues(horizontal=12.dp),pageSpacing=8.dp){page->
            val slide=slides[page]
            AyooRemoteImage(slide.imageUrl,slide.title.ifBlank{"AYOO"},Modifier.fillMaxWidth().aspectRatio(3f).clip(RoundedCornerShape(11.dp)).clickable(enabled=!slide.vendorId.isNullOrBlank()){state.navigate(Screen.StoreDetail(slide.vendorId!!))},ContentScale.Crop)
        }
    }
}

@Composable
private fun HomeSliderHeader(state:AyooState,slideCount:Int,currentPage:Int) {
    Row(Modifier.fillMaxWidth().padding(horizontal=14.dp,vertical=5.dp),verticalAlignment=Alignment.Bottom) {
        Column(horizontalAlignment=Alignment.CenterHorizontally) {
            Text("Home",color=AyooPink,fontWeight=FontWeight.Bold,fontSize=13.sp)
            Spacer(Modifier.height(4.dp));Box(Modifier.width(38.dp).height(2.dp).background(AyooPink))
        }
        Spacer(Modifier.width(18.dp))
        Text("For you",color=Ink,fontWeight=FontWeight.SemiBold,fontSize=13.sp,modifier=Modifier.clickable{state.navigate(Screen.ForYou)}.padding(bottom=6.dp))
        Spacer(Modifier.weight(1f))
        if(slideCount>1) Row(Modifier.padding(bottom=7.dp),horizontalArrangement=Arrangement.spacedBy(5.dp)) {
            repeat(slideCount){index->Box(Modifier.size(if(index==currentPage)7.dp else 5.dp).clip(CircleShape).background(if(index==currentPage)AyooPink else Color(0xFFD9CEDF)))}
        }
    }
}

@Composable
private fun SectionTitle(title: String, action: String? = null, onAction: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(14.dp, 9.dp, 14.dp, 5.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(title, fontSize = 18.sp, fontWeight = FontWeight.Bold, color = Ink, modifier = Modifier.weight(1f))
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
                Text(store.operatingStatusLabel, color = if (store.displayIsOpen) GoodGreen else Color(0xFFB3261E), fontSize = 10.sp, fontWeight = FontWeight.Bold)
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
private fun MartStoresScreen(state: AyooState) {
    LaunchedEffect(Unit) { state.refreshHome(force = true) }
    val marts=state.stores.filter { it.type==StoreType.MART }.sortedWith(compareByDescending<Store>{it.isOpen}.thenByDescending{it.rating})
    LazyColumn(Modifier.fillMaxSize(),contentPadding=PaddingValues(bottom=28.dp)) {
        item { Text("Mart stores",fontSize=22.sp,fontWeight=FontWeight.Bold,modifier=Modifier.padding(20.dp,16.dp,20.dp,6.dp));Text("Groceries and everyday essentials near you",color=MidGray,fontSize=13.sp,modifier=Modifier.padding(horizontal=20.dp,vertical=0.dp)) }
        if(marts.isEmpty()) item { EmptyState("No Mart stores yet","Available Mart vendors will appear here.") }
        else items(marts,key={it.id}) { store -> StoreCard(store){state.navigate(Screen.StoreDetail(store.id))} }
    }
}

@Composable
private fun LimitedDealsScreen(state: AyooState) {
    if(state.limitedDeals.isEmpty()) return
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(horizontal = 16.dp, vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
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
                            Text(deal.productName, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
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

@Composable
private fun SearchScreen(state: AyooState) {
    val productColumns=3
    val storeColumns=if(LocalConfiguration.current.screenWidthDp>=600)3 else 2
    var query by remember(state.searchQuerySeed) { mutableStateOf(state.searchQuerySeed) }
    var filter by remember { mutableStateOf("All") }
    var openOnly by remember { mutableStateOf(false) }
    var kind by remember { mutableStateOf("Products") }
    var showFilters by remember { mutableStateOf(false) }
    val scope=rememberCoroutineScope()
    val q=query.trim()
    LaunchedEffect(Unit){state.refreshHome(force=true);if(state.isLoggedIn)state.refreshCustomerData()}
    LaunchedEffect(q){if(q.isBlank())state.searchAvailableCatalog("")else{delay(120);state.searchAvailableCatalog(q)}}
    val searchSource=if(q.isNotBlank()&&state.catalogSearchLoadedQuery==q)state.catalogSearchStores else state.stores
    val searching=q.isNotBlank()&&(state.catalogSearchLoading||state.catalogSearchLoadedQuery!=q)
    val stores=searchSource.filter { store -> (filter=="All"||store.type.name.equals(filter,true))&&(!openOnly||store.displayIsOpen) }
    val storeResults=stores.filter { store -> q.isBlank()||smartStoreMatch(store,q) }
    val products=stores.flatMap { store ->
        store.products.filter { product -> state.canAddProduct(product) && smartProductMatch(product,q) }.map { store to it }
    }
    if(showFilters) AlertDialog(onDismissRequest={showFilters=false},title={Text("Find your favorites")},text={Column{
        listOf("All","Food","Mart","Pharmacy").forEach{type->FilterChip(selected=filter==type,onClick={filter=type},label={Text(type)})}
        Row(verticalAlignment=Alignment.CenterVertically){Switch(checked=openOnly,onCheckedChange={openOnly=it});Text("Open stores only")}
    }},confirmButton={TextButton(onClick={showFilters=false}){Text("Show results")}})
    Column(Modifier.fillMaxSize()) {
        Row(Modifier.fillMaxWidth().padding(16.dp,12.dp).height(48.dp).clip(RoundedCornerShape(14.dp)).background(SoftGray).padding(start=12.dp),verticalAlignment=Alignment.CenterVertically) {
            Icon(Icons.Filled.Search,"Search",tint=AyooPink,modifier=Modifier.size(25.dp));Spacer(Modifier.width(10.dp))
            BasicTextField(query,{value->query=value;if(value.isNotBlank())kind="Products"},singleLine=true,modifier=Modifier.weight(1f),textStyle=MaterialTheme.typography.bodyLarge.copy(color=Ink),keyboardOptions=KeyboardOptions(imeAction=ImeAction.Search),keyboardActions=KeyboardActions(onSearch={scope.launch{state.saveSearch(q)}}),decorationBox={inner->Box{if(query.isEmpty())Text("Search products or shops",color=MidGray);inner()}})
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
            item {
                Row(Modifier.fillMaxWidth().padding(16.dp,12.dp),verticalAlignment=Alignment.CenterVertically) {
                    Text(if(searching)"Searching…" else if(q.isBlank())"Explore AYOO" else "${if(kind=="Products")products.size else storeResults.size} results",fontWeight=FontWeight.Bold,modifier=Modifier.weight(1f))
                    if(searching)CircularProgressIndicator(Modifier.size(20.dp),strokeWidth=2.dp,color=AyooPink)
                }
            }
            if(kind=="Products") products.chunked(productColumns).forEach{row-> item {Row(Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=4.dp),horizontalArrangement=Arrangement.spacedBy(8.dp)){row.forEach{(store,product)->GalleryProductCard(store,product,state,Modifier.weight(1f))};repeat(productColumns-row.size){Spacer(Modifier.weight(1f))}}}}
            else storeResults.chunked(storeColumns).forEach{row->item {Row(Modifier.fillMaxWidth().padding(16.dp,6.dp),horizontalArrangement=Arrangement.spacedBy(12.dp)){row.forEach{GalleryStoreCard(it,state,Modifier.weight(1f))};repeat(storeColumns-row.size){Spacer(Modifier.weight(1f))}}}}
            if(!searching&&((kind=="Products"&&products.isEmpty())||(kind=="Shops"&&storeResults.isEmpty())))item{EmptyState("No results found","Try another product, shop or category.")}
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun StoreScreen(state: AyooState, store: Store) {
    var catalogChecking by remember(store.id) { mutableStateOf(true) }
    LaunchedEffect(store.id) {
        catalogChecking=true
        state.recheckBranchCatalog(store.id)
        catalogChecking=false
    }
    var category by remember(store.id) { mutableStateOf("All") }
    var menuSearch by remember(store.id) { mutableStateOf("") }
    var requestedItem by remember(store.id) { mutableStateOf("") }
    var requestedQuantity by remember(store.id) { mutableStateOf("1") }
    var requestedPrice by remember(store.id) { mutableStateOf("") }
    val requestedItems = remember(store.id) { mutableStateListOf<Triple<String,Int,Double>>() }
    var showAddItem by remember(store.id) { mutableStateOf(false) }
    var favoriteError by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    LaunchedEffect(store.id){if(store.id.toLongOrNull()!=null)state.recordStoreVisit(store.id)}

    if(showAddItem) AlertDialog(
        onDismissRequest={showAddItem=false},
        title={Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){Text("Add item",Modifier.weight(1f),fontWeight=FontWeight.Bold);IconButton(onClick={showAddItem=false}){Icon(Icons.Filled.Close,"Close")}}},
        text={
            Column(Modifier.fillMaxWidth().heightIn(max=460.dp).verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value=requestedItem,
                    onValueChange={requestedItem=it},
                    placeholder={Text("Product name")},
                    singleLine=true,
                    modifier=Modifier.fillMaxWidth(),
                    keyboardOptions=KeyboardOptions(imeAction=ImeAction.Next)
                )
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(
                        value=requestedQuantity,
                        onValueChange={requestedQuantity=it.filter(Char::isDigit).take(2)},
                        label={Text("Qty")},
                        singleLine=true,
                        modifier=Modifier.width(88.dp),
                        keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Number)
                    )
                    OutlinedTextField(
                        value=requestedPrice,
                        onValueChange={value->requestedPrice=value.filter{it.isDigit()||it=='.'}.take(10)},
                        label={Text("Estimated price")},
                        prefix={Text("₱")},
                        singleLine=true,
                        modifier=Modifier.weight(1f),
                        keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Decimal)
                    )
                }
                Button(
                    onClick={
                        val name=requestedItem.trim()
                        val qty=requestedQuantity.toIntOrNull()?.coerceIn(1,99)?:1
                        val price=requestedPrice.toDoubleOrNull()?.coerceIn(0.01,1000000.0)
                        if(name.isNotEmpty()&&price!=null){requestedItems.add(Triple(name,qty,price));requestedItem="";requestedQuantity="1";requestedPrice=""}
                    },
                    enabled=requestedItem.isNotBlank() && (requestedPrice.toDoubleOrNull()?:0.0)>0,
                    modifier=Modifier.fillMaxWidth().height(50.dp),
                    colors=ButtonDefaults.buttonColors(containerColor=AyooPink)
                ){Icon(Icons.Filled.Add,null);Spacer(Modifier.width(5.dp));Text("Add item",fontWeight=FontWeight.Bold)}
                requestedItems.forEachIndexed { index,item ->
                    Surface(color=Color(0xFFFFF3FB),shape=RoundedCornerShape(10.dp),modifier=Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(start=11.dp),verticalAlignment=Alignment.CenterVertically) {
                            Text("${item.second} × ${item.first} · ${money(item.third)} each",modifier=Modifier.weight(1f),fontSize=14.sp)
                            IconButton(onClick={requestedItems.removeAt(index)}){Icon(Icons.Filled.Close,"Remove ${item.first}")}
                        }
                    }
                }
            }
        },
        confirmButton={
            Button(
                onClick={
                    requestedItems.forEach { item -> state.addCustomBrandItem(store,item.first,item.third,item.second) }
                    requestedItems.clear()
                    showAddItem=false
                },
                enabled=requestedItems.isNotEmpty() && store.displayIsOpen,
                colors=ButtonDefaults.buttonColors(containerColor=AyooPink)
            ){Text("Continue (${requestedItems.size})")}
        },
        dismissButton={TextButton(onClick={showAddItem=false}){Text("Cancel")}}
    )

    LazyColumn(Modifier.fillMaxSize().background(Color(0xFFFFFBFE)), contentPadding = PaddingValues(bottom = 16.dp)) {
        item {
            Box(Modifier.fillMaxWidth().height(236.dp)) {
                AyooRemoteImage(store.bannerUrl ?: store.imageUrl,store.emoji,Modifier.fillMaxWidth().height(168.dp),ContentScale.Crop)
                Surface(Modifier.align(Alignment.BottomCenter).fillMaxWidth().padding(horizontal=10.dp),shape=RoundedCornerShape(14.dp),color=Color.White,shadowElevation=4.dp) {
                    Row(Modifier.padding(11.dp), verticalAlignment = Alignment.CenterVertically) {
                        AyooRemoteImage(store.logoUrl ?: store.imageUrl,store.emoji,Modifier.size(58.dp).clip(CircleShape),ContentScale.Crop)
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text(store.name, fontWeight = FontWeight.Bold, fontSize = 16.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
                            Text(store.operatingStatusLabel, color = if (store.displayIsOpen) GoodGreen else Color(0xFFB3261E), fontSize = 11.sp,fontWeight=FontWeight.Bold)
                            Text("★ ${store.rating}",color=Color(0xFFE2A600),fontSize=11.sp)
                        }
                        IconButton(onClick={scope.launch{favoriteError=state.toggleStoreFavorite(store.id)}}){Icon(Icons.Filled.Favorite,"Follow store",tint=if(state.isStoreFavorite(store.id))AyooPink else Color(0xFFD5CFD9))}
                    }
                }
            }
            if (favoriteError != null) Text(favoriteError!!, color = Color(0xFFB3261E), fontSize = 11.sp, modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp))
        }
        item {
            OutlinedTextField(
                value=menuSearch,
                onValueChange={value->
                    menuSearch=value
                    if(value.isNotBlank())category="All"
                },
                placeholder={Text("Search products")},
                leadingIcon={Icon(Icons.Filled.Search,null)},
                singleLine=true,
                modifier=Modifier.fillMaxWidth().padding(12.dp,4.dp,12.dp,0.dp)
            )
        }
        stickyHeader {
            Surface(color=Color(0xFFFFFBFE),shadowElevation=2.dp) {
            LazyRow(contentPadding=PaddingValues(horizontal=12.dp,vertical=8.dp),horizontalArrangement=Arrangement.spacedBy(7.dp)) {
                items((listOf("All")+store.categories).distinct()) { cat ->
                    Surface(
                        modifier=Modifier.clickable{category=cat},
                        shape=RoundedCornerShape(18.dp),
                        color=if(category==cat)Color(0xFFFFE6F8)else Color.White,
                        border=androidx.compose.foundation.BorderStroke(1.dp,if(category==cat)AyooPink else Color(0xFFE2DFE5))
                    ){Text(cat,modifier=Modifier.padding(horizontal=13.dp,vertical=7.dp),color=if(category==cat)AyooPink else Ink,fontSize=12.sp,fontWeight=if(category==cat)FontWeight.Bold else FontWeight.Medium)}
                }
            }
            }
        }
        val menuProducts=store.products.filter { product ->
            (menuSearch.isNotBlank()||category=="All"||product.category==category) && smartProductMatch(product,menuSearch)
        }
        if(menuProducts.isEmpty()) item { Text("No products found.",color=MidGray,modifier=Modifier.fillMaxWidth().padding(28.dp),textAlign=TextAlign.Center) }
        items(menuProducts.chunked(2)) { row ->
            Row(Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=5.dp),horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                row.forEach { product ->
                    BrandProductCard(
                        product=product,
                        favorite=state.isProductFavorite(product.id),
                        available=!catalogChecking && state.canAddProduct(product),
                        onFavorite={scope.launch{favoriteError=state.toggleProductFavorite(product.id)}},
                        onAdd={state.add(product)},
                        modifier=Modifier.weight(1f)
                    )
                }
                if(row.size==1)Spacer(Modifier.weight(1f))
            }
        }
        if(store.type==StoreType.PHARMACY) item {
            OutlinedButton(
                onClick={state.startPrescription(store)},
                enabled=store.displayIsOpen,
                modifier=Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=6.dp).height(52.dp),
                border=androidx.compose.foundation.BorderStroke(1.dp,AyooPink)
            ){Icon(Icons.Filled.Add,null,tint=AyooPink);Spacer(Modifier.width(6.dp));Text("Prescription",fontWeight=FontWeight.Bold,color=AyooPink)}
        }
        if(store.catalogSource) item {
            Button(
                onClick={showAddItem=true},
                enabled=store.displayIsOpen,
                modifier=Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=6.dp).height(52.dp),
                colors=ButtonDefaults.buttonColors(containerColor=AyooPink),
                shape=RoundedCornerShape(14.dp)
            ){Text("+ Add item",fontWeight=FontWeight.Bold,fontSize=16.sp)}
        }
        item {
            if(state.cartCount()>0) Button(
                onClick={state.navigate(Screen.Cart)},
                modifier=Modifier.fillMaxWidth().padding(12.dp,8.dp,12.dp,12.dp).height(50.dp),
                colors=ButtonDefaults.buttonColors(containerColor=AyooPink),
                shape=RoundedCornerShape(14.dp)
            ){Text("View Cart (${state.cartCount()})  •  ${money(state.subtotal())}",fontWeight=FontWeight.Bold)}
        }
    }
}

private fun smartProductMatch(product: Product, rawQuery: String): Boolean {
    val query=normalizeProductSearch(rawQuery)
    if(query.isBlank())return true
    val searchable=normalizeProductSearch(product.name+" "+product.description+" "+product.category)
    return query.split(' ').filter(String::isNotBlank).all { term -> searchable.contains(term) }
}

private fun smartStoreMatch(store: Store, rawQuery: String): Boolean {
    val query=normalizeProductSearch(rawQuery)
    if(query.isBlank())return true
    val searchable=normalizeProductSearch(store.name+" "+store.subtitle+" "+store.products.joinToString(" "){it.name+" "+it.category})
    return query.split(' ').filter(String::isNotBlank).all { term -> searchable.contains(term) }
}

private fun normalizeProductSearch(value: String): String = java.text.Normalizer
    .normalize(value,java.text.Normalizer.Form.NFD)
    .replace(Regex("\\p{M}+"),"")
    .lowercase()
    .replace(Regex("[^a-z0-9]+")," ")
    .trim()

@Composable
private fun BrandProductCard(
    product: Product,
    favorite: Boolean,
    available: Boolean,
    onFavorite: () -> Unit,
    onAdd: () -> Unit,
    modifier: Modifier = Modifier
) {
    Card(modifier=modifier,shape=RoundedCornerShape(14.dp),colors=CardDefaults.cardColors(containerColor=Color.White),border=androidx.compose.foundation.BorderStroke(1.dp,Color(0xFFECE7EF))) {
        Box {
            AyooRemoteImage(product.imageUrl,product.emoji,Modifier.fillMaxWidth().aspectRatio(1f),ContentScale.Crop,maxDecodeSide=560)
            Surface(onClick=onFavorite,modifier=Modifier.align(Alignment.TopEnd).padding(7.dp).size(34.dp),shape=CircleShape,color=Color.White.copy(alpha=.94f),shadowElevation=2.dp) {
                Box(contentAlignment=Alignment.Center){Icon(Icons.Filled.Favorite,"Favorite ${product.name}",tint=if(favorite)AyooPink else Color(0xFFBDB7C1),modifier=Modifier.size(20.dp))}
            }
            Surface(onClick=onAdd,enabled=available,modifier=Modifier.align(Alignment.BottomEnd).padding(8.dp).size(38.dp),shape=CircleShape,color=if(available)AyooPink else Color(0xFFBDB7C1),shadowElevation=3.dp) {
                Box(contentAlignment=Alignment.Center){Icon(Icons.Filled.Add,"Add ${product.name}",tint=Color.White,modifier=Modifier.size(24.dp))}
            }
        }
        Column(Modifier.padding(horizontal=9.dp,vertical=8.dp),verticalArrangement=Arrangement.spacedBy(3.dp)) {
            Text(product.name,fontWeight=FontWeight.Bold,fontSize=13.sp,maxLines=2,overflow=TextOverflow.Ellipsis,modifier=Modifier.heightIn(min=36.dp))
            Text(money(product.price),color=AyooPink,fontWeight=FontWeight.Bold,fontSize=14.sp)
            if(!available)Text("Unavailable",color=Color(0xFFB3261E),fontSize=10.sp,fontWeight=FontWeight.SemiBold)
        }
    }
}

@Composable
private fun StoreTab(label: String, selected: Boolean, modifier: Modifier, onClick: () -> Unit) {
    Column(modifier.clickable(onClick=onClick).padding(top=10.dp),horizontalAlignment=Alignment.CenterHorizontally) {
        Text(label, color = if (selected) AyooPink else MidGray, fontWeight = if(selected)FontWeight.Bold else FontWeight.Medium,fontSize=13.sp)
        Spacer(Modifier.height(9.dp));Box(Modifier.fillMaxWidth().height(2.dp).background(if(selected)AyooPink else Color.Transparent))
    }
}

@Composable
private fun ProductRow(product: Product, favorite: Boolean, onFavorite: () -> Unit, onAdd: () -> Unit, canOrder: Boolean) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 5.dp).clip(RoundedCornerShape(11.dp)).background(Color.White).border(1.dp, Color(0xFFEAE7EC), RoundedCornerShape(11.dp)).padding(9.dp), verticalAlignment = Alignment.CenterVertically) {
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
        Box(Modifier.size(78.dp)) {
            AyooRemoteImage(product.imageUrl,product.emoji,Modifier.fillMaxSize().clip(RoundedCornerShape(8.dp)),ContentScale.Crop)
            val available=product.isAvailable&&canOrder&&(product.stockQuantity==null||product.stockQuantity>0)
            Surface(modifier=Modifier.align(Alignment.BottomEnd).size(34.dp).clickable(enabled=available,onClick=onAdd),shape=CircleShape,color=if(available)AyooPink else Color.LightGray,shadowElevation=2.dp) { Box(contentAlignment=Alignment.Center) { Icon(Icons.Filled.ShoppingCart,"Add "+product.name,tint=Color.White,modifier=Modifier.size(21.dp)) } }
        }
    }
}

@Composable
private fun CartScreen(state: AyooState) {
    val context=LocalContext.current
    var orderPlaced by remember { mutableStateOf<OrderSummary?>(null) }
    var paymentModalMessage by remember { mutableStateOf<String?>(null) }
    val checkoutAddresses=(listOfNotNull(state.selectedDeliveryAddress)+state.addresses).distinctBy{it.id}
    var selectedAddressId by remember { mutableStateOf<Long?>(null) }
    var deliveryAddress by remember { mutableStateOf("") }
    var deliveryLatitude by remember { mutableStateOf<Double?>(null) }
    var deliveryLongitude by remember { mutableStateOf<Double?>(null) }
    var paymentMethod by remember { mutableStateOf("wallet") }
    var onlinePaymentUrl by remember { mutableStateOf<String?>(null) }
    val paymentDraft=remember {RegistrationDraft(context)}
    val paymentDraftKey="cart_payment_${state.currentUser?.id}"
    var onlinePaymentRef by remember { mutableStateOf(paymentDraft.read(paymentDraftKey,"").takeIf {it.isNotBlank()}) }
    val codGps = rememberCustomerCodState(state.walletAuthToken)
    LaunchedEffect(codGps.eligible) { if (!codGps.eligible && paymentMethod=="cod") paymentMethod="wallet" }
    var notes by remember { mutableStateOf("") }
    var tipText by remember { mutableStateOf("0") }
    var promoInput by remember { mutableStateOf("") }
    var appliedPromoCode by remember { mutableStateOf("") }
    var showPromoDialog by remember { mutableStateOf(false) }
    var showTipDialog by remember { mutableStateOf(false) }
    var pricingQuote by remember { mutableStateOf<com.jcdevstudio.ayoocustomerapp.core.network.PricingQuote?>(null) }
    var quoteLoading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    if(showPromoDialog) AlertDialog(
        onDismissRequest={showPromoDialog=false},
        title={Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){Text("Promo",Modifier.weight(1f),fontWeight=FontWeight.Bold);IconButton(onClick={showPromoDialog=false}){Icon(Icons.Filled.Close,"Close promo")}}},
        text={Column(verticalArrangement=Arrangement.spacedBy(8.dp)){
            OutlinedTextField(value=promoInput,onValueChange={promoInput=it.uppercase().take(50);error=null},label={Text("Promo code")},singleLine=true,modifier=Modifier.fillMaxWidth())
            pricingQuote?.promoName?.let { Text("✓ $it",color=GoodGreen,fontSize=12.sp,fontWeight=FontWeight.SemiBold) }
            if(appliedPromoCode.isNotBlank()&&pricingQuote?.promoCode==null&&!quoteLoading)Text("Promo not applied.",color=MidGray,fontSize=11.sp)
        }},
        confirmButton={Button(enabled=!quoteLoading&&deliveryLatitude!=null&&deliveryLongitude!=null,onClick={appliedPromoCode=promoInput.trim();showPromoDialog=false},colors=ButtonDefaults.buttonColors(containerColor=AyooPink)){Text(if(quoteLoading)"Checking..." else "OK")}}
    )
    if(showTipDialog) AlertDialog(
        onDismissRequest={showTipDialog=false},
        title={Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){Text("Tip your rider",Modifier.weight(1f),fontWeight=FontWeight.Bold);IconButton(onClick={showTipDialog=false}){Icon(Icons.Filled.Close,"Close tip")}}},
        text={Column(verticalArrangement=Arrangement.spacedBy(9.dp)){
            Text("100% of the tip is added to the rider's earnings.",color=MidGray,fontSize=11.sp)
            Row(horizontalArrangement=Arrangement.spacedBy(6.dp)){listOf(0,20,50,100).forEach{amount->FilterChip(selected=tipText.toDoubleOrNull()==amount.toDouble(),onClick={tipText=amount.toString()},label={Text(if(amount==0)"No tip" else "₱$amount")})}}
            OutlinedTextField(value=tipText,onValueChange={tipText=it.filter{ch->ch.isDigit()||ch=='.'}.take(7);error=null},label={Text("Custom tip (₱)")},singleLine=true,modifier=Modifier.fillMaxWidth())
        }},
        confirmButton={Button(onClick={showTipDialog=false},colors=ButtonDefaults.buttonColors(containerColor=AyooPink)){Text("OK")}}
    )

    fun checkOnlinePayment() {
        val ref=onlinePaymentRef?:return
        scope.launch {
            state.finishOnlineOrderPayment(ref).onSuccess { paidOrder ->
                if(paidOrder!=null){onlinePaymentUrl=null;onlinePaymentRef=null;paymentDraft.write(paymentDraftKey,"");orderPlaced=paidOrder}
                else error="Payment is not confirmed yet. Complete the payment, then tap Check again."
            }.onFailure { error=it.message?:"Unable to confirm payment." }
        }
    }

    LaunchedEffect(Unit) { if(onlinePaymentRef!=null)checkOnlinePayment() }
    val paymentReturn=GoogleSignInFlow.paymentReturned
    LaunchedEffect(paymentReturn) {
        if(paymentReturn!=null && paymentReturn==onlinePaymentRef){GoogleSignInFlow.paymentReturned=null;onlinePaymentUrl=null;checkOnlinePayment()}
    }
    onlinePaymentUrl?.let { destination ->
        WalletPaymentDialog(destination,onClose={onlinePaymentUrl=null;checkOnlinePayment()},onReturn={onlinePaymentUrl=null;checkOnlinePayment()})
    }

    paymentModalMessage?.let { message ->
        AlertDialog(
            onDismissRequest = { paymentModalMessage = null },
            title = { Text(if (message.contains("insufficient", true)) "AYOO Pay insufficient balance" else "Complete payment first") },
            text = { Text(message) },
            confirmButton = {
                Button(
                    onClick = {
                        paymentModalMessage = null
                        paymentMethod = "wallet"
                        state.navigate(Screen.Wallet)
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text("Top up AYOO Pay") }
            },
            dismissButton = { TextButton(onClick = { paymentModalMessage = null }) { Text("Choose another") } }
        )
    }

    if (orderPlaced != null) {
        AlertDialog(
            onDismissRequest = {},
            icon = { Icon(Icons.Filled.CheckCircle, null, tint = GoodGreen, modifier = Modifier.size(52.dp)) },
            title = { Text("Order placed!") },
            text = {
                Text(
                    "Order #${orderPlaced!!.displayOrderNo} is now ${orderPlaced!!.status.lowercase()}. " +
                        "You can follow its status in MyFind or My Orders."
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        val placedOrderNo = orderPlaced!!.id
                        orderPlaced = null
                        state.navigate(Screen.OrderDetail(placedOrderNo), rememberCurrent = false)
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text("Order details") }
            },
            dismissButton = {
                OutlinedButton(
                    onClick = {
                        orderPlaced = null
                        state.navigate(Screen.Home, rememberCurrent = false)
                    }
                ) { Text("Add order") }
            }
        )
    }

    if (state.cart.isEmpty()) {
        EmptyState("Your cart is empty", "Add food, groceries or pharmacy items to get started.")
        return
    }

    val checkoutStore = state.store(state.cart.first().product.storeId)
    LaunchedEffect(state.cart.size) { if(state.cart.size<=1&&state.shoppingPreference=="remove_unavailable")state.shoppingPreference="ask_first" }
    LaunchedEffect(checkoutStore.id,checkoutStore.fulfillmentMode,checkoutStore.sandboxModel2) {
        if(checkoutStore.fulfillmentMode=="smart_pabili"&&!checkoutStore.sandboxModel2&&paymentMethod!="wallet")paymentMethod="wallet"
    }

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

            if (checkoutStore.fulfillmentMode == "smart_pabili") item {
                Card(Modifier.fillMaxWidth(),colors=CardDefaults.cardColors(containerColor=Color(0xFFFFF3FB))) { Column(Modifier.padding(14.dp),verticalArrangement=Arrangement.spacedBy(8.dp)) {
                    Text("AYOO Assisted Purchase",style=MaterialTheme.typography.titleMedium,fontWeight=FontWeight.Bold)
                    Text("Prices and availability are confirmed before purchase. Any increase or substitution needs your approval.",color=MidGray,fontSize=12.sp)
                    Text("If an item is unavailable:",fontWeight=FontWeight.SemiBold,fontSize=13.sp)
                    (listOf("preapproved" to "Use My Pre-Approved Alternatives","ask_first" to "Ask Me First") + if(state.cart.size>1)listOf("remove_unavailable" to "Remove Unavailable Items") else emptyList()).forEach { (value,label) ->
                        val selected=state.shoppingPreference==value
                        OutlinedButton(onClick={state.shoppingPreference=value},modifier=Modifier.fillMaxWidth(),border=androidx.compose.foundation.BorderStroke(1.dp,if(selected)AyooPink else Color(0xFFE1DCE4)),colors=ButtonDefaults.outlinedButtonColors(containerColor=if(selected)AyooPink.copy(alpha=.10f) else Color.White)) {
                            if(selected){Icon(Icons.Filled.CheckCircle,null,tint=AyooPink);Spacer(Modifier.width(7.dp))}
                            Text(label,color=if(selected)AyooPink else Ink,fontWeight=if(selected)FontWeight.Bold else FontWeight.Normal)
                        }
                    }
                    if(state.shoppingPreference=="preapproved") state.cart.forEach { line ->
                        var alt by remember(line.product.id) {mutableStateOf("")};var qty by remember(line.product.id) {mutableStateOf("1")};var cap by remember(line.product.id) {mutableStateOf("")}
                        fun saveAlternative(){val all=org.json.JSONObject(state.shoppingAlternatives);if(alt.isNotBlank()&&(cap.toDoubleOrNull()?:0.0)>0.0)all.put(line.product.id,org.json.JSONObject().put("name",alt.trim()).put("quantity",qty.toIntOrNull()?:0).put("max_total",cap.toDoubleOrNull()?:0.0))else all.remove(line.product.id);state.shoppingAlternatives=all.toString()}
                        Text("Alternative for ${line.product.name}",fontWeight=FontWeight.SemiBold)
                        OutlinedTextField(value=alt,onValueChange={alt=it;saveAlternative()},label={Text("Exact alternative name")},modifier=Modifier.fillMaxWidth())
                        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){OutlinedTextField(value=qty,onValueChange={qty=it;saveAlternative()},label={Text("Max qty")},modifier=Modifier.weight(1f));OutlinedTextField(value=cap,onValueChange={cap=it;saveAlternative()},label={Text("Max total ₱")},modifier=Modifier.weight(1f))}
                    }
                } }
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
                        if(line.configurationSummary.isNotBlank())Text(line.configurationSummary,color=MidGray,fontSize=11.sp,maxLines=3)
                        Text(money(line.product.price), color = AyooPink, fontWeight = FontWeight.Bold)
                    }
                    QuantityStepper(
                        line.quantity,
                        { state.decrementLine(line) },
                        { state.increment(line) }
                    )
                }
            }

            item {
                Spacer(Modifier.height(4.dp))
                Text("Checkout", fontSize = 21.sp, fontWeight = FontWeight.Bold)
            }

            item {
                val paymentChoices=if(checkoutStore.fulfillmentMode=="smart_pabili"&&!checkoutStore.sandboxModel2)listOf("wallet" to R.drawable.pay_qrph) else listOf("gcash" to R.drawable.pay_gcash,"maya" to R.drawable.pay_maya,"shopeepay" to R.drawable.pay_shopeepay,"wallet" to R.drawable.pay_qrph)
                LazyRow(horizontalArrangement=Arrangement.spacedBy(8.dp),contentPadding=PaddingValues(vertical=4.dp)) {
                    if(checkoutStore.fulfillmentMode!="smart_pabili"||checkoutStore.sandboxModel2)item { OutlinedButton(onClick={if(codGps.eligible){paymentMethod="cod";error=null}else state.navigate(Screen.CodVerification)},border=androidx.compose.foundation.BorderStroke(1.dp,if(paymentMethod=="cod")AyooPink else Color.LightGray),colors=ButtonDefaults.outlinedButtonColors(containerColor=if(codGps.eligible)Color.Transparent else Color(0xFFF0EEF2))){Text(if(codGps.eligible)"COD" else "COD · Locked",color=if(paymentMethod=="cod")AyooPink else if(codGps.eligible)Ink else MidGray)} }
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
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    OutlinedButton(onClick={showPromoDialog=true},modifier=Modifier.weight(1f)){Text(if(appliedPromoCode.isBlank())"Promo" else "Promo ✓")}
                    OutlinedButton(onClick={showTipDialog=true},modifier=Modifier.weight(1f)){Text(if((tipText.toDoubleOrNull()?:0.0)>0)"Tip · ₱$tipText" else "Tip")}
                }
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

            if (!checkoutStore.isOpen) { item { Text(checkoutStore.orderingUnavailableLabel, color = Color(0xFFB3261E), fontWeight = FontWeight.Bold) } }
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
                SummaryRow("Items (${state.cartCount()})", pricingQuote?.purchaseSubtotal ?: state.subtotal())
                SummaryRow(if ((pricingQuote?.distanceKm ?: 0.0) > 0) "Delivery fee (${String.format(Locale.US, "%.1f", pricingQuote!!.distanceKm)} km)" else "Delivery fee", delivery)
                if (discount > 0) SummaryRow("Promo discount", -discount)
                if (tipAmount > 0) SummaryRow("Rider tip", tipAmount)
                Divider(Modifier.padding(vertical = 10.dp))
                SummaryRow("Total", checkoutTotal, bold = true)
                Spacer(Modifier.height(10.dp))
                Button(
                    onClick = {
                        if (!state.isLoggedIn) {
                            state.requestAuthentication(Screen.Cart)
                            return@Button
                        }
                        when {
                            !checkoutStore.isOpen -> error = checkoutStore.orderingUnavailableLabel
                            checkoutStore.minimumOrder > 0 && state.subtotal() < checkoutStore.minimumOrder -> error = "Minimum order is ${money(checkoutStore.minimumOrder)}."
                            selectedAddressId == null || deliveryAddress.isBlank() -> error = "Choose a delivery address and map pin."
                            deliveryLatitude == null || deliveryLongitude == null -> error = "This saved address needs an exact map pin. Edit it in Account → Saved addresses."
                            paymentMethod !in setOf("wallet", "cod") -> scope.launch {
                                error=null
                                if(onlinePaymentRef!=null) {
                                    if(paymentMethod=="gcash")runCatching { AyooApiClient.resumeGcashOrderPayment(state.walletAuthToken!!,onlinePaymentRef!!) }.onSuccess { pending -> if(pending.paid)checkOnlinePayment() else if(pending.redirectUrl!=null)onlinePaymentUrl=pending.redirectUrl else checkOnlinePayment() }.onFailure { error=it.message }
                                    else checkOnlinePayment()
                                    return@launch
                                }
                                state.startOnlineOrderPayment(deliveryAddress,deliveryLatitude!!,deliveryLongitude!!,paymentMethod,checkoutTotal,java.util.UUID.randomUUID().toString()).onSuccess { payment ->
                                    onlinePaymentRef=payment.reference;paymentDraft.write(paymentDraftKey,payment.reference)
                                    if(payment.paid)checkOnlinePayment()
                                    else if(payment.redirectUrl!=null)onlinePaymentUrl=payment.redirectUrl
                                    else checkOnlinePayment()
                                }.onFailure { error=it.message?:"Unable to start online payment." }
                            }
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
                                    .onFailure {
                                        val message = it.message ?: "Unable to place order."
                                        if (message.contains("AYOO Pay", true) || message.contains("balance", true)) {
                                            paymentModalMessage = "Insufficient AYOO Pay balance for this order. Add funds or select another payment option. No order was placed."
                                        } else error = message
                                    }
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
    LaunchedEffect(state.defaultLatitude,state.defaultLongitude) {
        state.refreshHome()
    }
    val pharmacies=(state.pabiliStores+state.branchStores+state.stores)
        .distinctBy { it.id }
        .filter { it.type==StoreType.PHARMACY && (it.brandSlug==null || it.branchRecommended) }
        .sortedWith(compareByDescending<Store>{it.displayIsOpen}.thenBy{it.branchRouteKm?:Double.MAX_VALUE})
    LazyColumn(Modifier.fillMaxSize(),contentPadding=PaddingValues(horizontal=16.dp,vertical=12.dp),verticalArrangement=Arrangement.spacedBy(10.dp)) {
        item { Text("Pharmacies near you",fontSize=22.sp,fontWeight=FontWeight.Bold) }
        if(state.homeLoading||state.pabiliLoading)item { LinearProgressIndicator(Modifier.fillMaxWidth()) }
        if(!state.homeLoading&&!state.pabiliLoading&&pharmacies.isEmpty())item { EmptyState("No pharmacy found","Try another delivery address from the top bar.") }
        items(pharmacies,key={"pharmacy-${it.id}"}) { store -> StoreCard(store) { state.navigate(Screen.StoreDetail(store.id)) } }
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
                    Text("Order #${active.displayOrderNo} • ${active.storeName}")
                    Text(active.status, color = AyooPink, fontWeight = FontWeight.SemiBold)
                    Text("ETA ${active.eta}", color = MidGray)
                    if (active.trackingAvailable) {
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

    val storeSignature = stores.joinToString("|") { "${it.id}:${it.logoUrl}:${it.imageUrl}:${it.latitude}:${it.longitude}" }
    LaunchedEffect(storeSignature) {
        val loaded = mutableMapOf<String, Drawable>()
        for (store in stores) {
            loaded[store.id] = loadVendorProfileMarker(context, store.logoUrl ?: store.imageUrl, store.emoji)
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
        while (true) {
            val result = state.loadTracking(orderNo)
            if (result.isSuccess) {
                val fresh = result.getOrThrow()
                tracking = fresh
                error = null

                // This is the same cached Google two-wheeler route returned to
                // the Rider app and Command Center by the AYOO backend.
                roadRoute = fresh.liveRoute
            } else {
                error = result.exceptionOrNull()?.message ?: "Unable to load rider location."
            }

            loading = false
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
                val pickupLeg = data.status.lowercase() == "rider_assigned"
                RiderLiveMap(
                    riderLat = riderLocation.latitude,
                    riderLng = riderLocation.longitude,
                    storeLat = if (pickupLeg) data.storeLocation?.latitude else null,
                    storeLng = if (pickupLeg) data.storeLocation?.longitude else null,
                    deliveryLat = if (pickupLeg) null else data.deliveryLocation?.latitude,
                    deliveryLng = if (pickupLeg) null else data.deliveryLocation?.longitude,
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
                            Text("Order #${data?.orderNo ?: orderNo}", color = MidGray, fontSize = 12.sp)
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

                    data?.dispatchNotice?.let { Text(it, color=MaterialTheme.colorScheme.onSurfaceVariant, fontSize=13.sp) }
                    data?.sharedDeliveryEtaUtc?.let { eta ->
                        val arrival=runCatching { java.time.LocalDateTime.parse(eta.replace(' ', 'T')).atOffset(java.time.ZoneOffset.UTC).atZoneSameInstant(java.time.ZoneId.of("Asia/Manila")).format(java.time.format.DateTimeFormatter.ofPattern("h:mm a")) }.getOrDefault(eta)
                        Text("Estimated arrival · $arrival", fontWeight=FontWeight.SemiBold, color=MaterialTheme.colorScheme.primary)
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
                                    Text(if(data?.sharedDeliveryEtaUtc != null) "Route to your location" else "ETA ${formatRouteEta(route.durationSeconds)}", color = GoodGreen, fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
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
                                onClick = { com.jcdevstudio.ayoocustomerapp.calling.CallApi.launch(context,"order",orderNo) },
                                enabled = data?.status !in listOf("delivered", "cancelled"),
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
internal fun CustomerOrderChatScreen(state: AyooState, orderNo: String, otherName: String, onBack: () -> Unit) {
    CustomerOrderChatContent(orderNo, state.orders.firstOrNull { it.id == orderNo }?.displayOrderNo ?: orderNo, otherName,
        loadMessages = { state.loadOrderMessages(orderNo) },
        sendMessage = { state.sendOrderMessage(orderNo, it) },
        sendImageMessage = { bytes, caption -> state.sendOrderImageMessage(orderNo, bytes, caption) }, onBack = onBack)
}

@Composable
internal fun CustomerCallOrderChat(token: String, orderId: Long, otherName: String, onBack: () -> Unit) {
    CustomerOrderChatContent(orderId.toString(), orderId.toString(), otherName,
        loadMessages = { runCatching { AyooApiClient.loadOrderMessages(token, orderId.toString(), byId = true) } },
        sendMessage = { runCatching { AyooApiClient.sendOrderMessage(token, orderId.toString(), it, byId = true) } },
        sendImageMessage = { bytes, caption -> runCatching { AyooApiClient.sendOrderImageMessage(token, orderId.toString(), bytes, caption, byId = true) } }, onBack = onBack)
}

@Composable
private fun CustomerOrderChatContent(
    orderNo: String, displayOrderNo: String, otherName: String,
    loadMessages: suspend () -> Result<List<OrderMessage>>,
    sendMessage: suspend (String) -> Result<List<OrderMessage>>,
    sendImageMessage: suspend (ByteArray, String) -> Result<List<OrderMessage>>,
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
            runCatching { withContext(Dispatchers.Default) { ImageUploadOptimizer.toWebp(rawBytes, maxSide = 1600, quality = 78) } }
                .fold(
                    onSuccess = { webp -> sendImageMessage(webp, text.trim()).onSuccess { fresh -> replaceMessages(fresh); text=""; error=null }.onFailure { error=it.message ?: "Unable to send image." } },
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
            loadMessages().onSuccess { replaceMessages(it); error=null }.onFailure { error=it.message ?: "Unable to load messages." }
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
                    Column(Modifier.weight(1f).padding(start=10.dp)){Text(otherName,fontWeight=FontWeight.Black,fontSize=16.sp);Text("Order #$displayOrderNo • Active now",color=GoodGreen,fontSize=10.sp)}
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
                    IconButton(onClick={val outgoing=text.trim();if(outgoing.isNotEmpty()&&!sending){sending=true;scope.launch{sendMessage(outgoing).onSuccess{fresh->replaceMessages(fresh);text="";error=null}.onFailure{error=it.message?:"Unable to send message."};sending=false}}},enabled=text.isNotBlank()&&!sending){Icon(Icons.Filled.Send,"Send",tint=Color(0xFF5B3CC4))}
                }
            }
        }
    }
}

private fun routeStopsFor(data: OrderTracking): List<ApiGeoPoint> {
    val rider = data.rider?.location ?: return emptyList()
    val stops = mutableListOf(rider)
    val status = data.status.lowercase()

    if (status !in listOf("picked_up", "on_the_way", "delivered")) {
        data.storeLocation?.let(stops::add)
    } else {
        data.deliveryLocation?.let(stops::add)
    }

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
    val resource = when (kind) {
        AyooMapMarkerKind.RIDER -> R.drawable.ic_ayoo_map_rider
        AyooMapMarkerKind.STORE -> R.drawable.ic_ayoo_map_store
        AyooMapMarkerKind.CUSTOMER -> R.drawable.ic_ayoo_map_customer
    }
    val source = BitmapFactory.decodeResource(context.resources, resource)
    val size = (52f * context.resources.displayMetrics.density).roundToInt()
    return BitmapDrawable(context.resources, Bitmap.createScaledBitmap(source, size, size, true))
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
    val mapView = remember { GoogleMapView(context).apply { onCreate(Bundle()); onResume() } }
    var googleMap by remember { mutableStateOf<com.google.android.gms.maps.GoogleMap?>(null) }
    DisposableEffect(mapView) { onDispose { mapView.onPause(); mapView.onDestroy() } }

    Box(modifier = modifier.background(Color(0xFFE9E7EC))) {
        AndroidView(
            modifier = Modifier.fillMaxSize(),
            factory = {
                mapView.apply {
                    getMapAsync { ready ->
                        googleMap = ready
                        ready.uiSettings.isMapToolbarEnabled = false
                        ready.uiSettings.isCompassEnabled = true
                        ready.uiSettings.isZoomControlsEnabled = false
                    }
                }
            },
            update = { view ->
                val ready = googleMap ?: return@AndroidView
                ready.clear()
                val rider = LatLng(riderLat, riderLng)
                ready.addMarker(MarkerOptions().position(rider).title("AYOO Rider").snippet("Live rider location").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_AZURE)))
                val pickup = if (storeLat != null && storeLng != null) LatLng(storeLat, storeLng) else null
                val dropoff = if (deliveryLat != null && deliveryLng != null) LatLng(deliveryLat, deliveryLng) else null
                pickup?.let { ready.addMarker(MarkerOptions().position(it).title("Pickup").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_ROSE))) }
                dropoff?.let { ready.addMarker(MarkerOptions().position(it).title("Deliver to").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_VIOLET))) }
                val route = roadRoute?.points?.map { LatLng(it.latitude, it.longitude) }.orEmpty()
                if (route.size > 1) ready.addPolyline(PolylineOptions().addAll(route).color(android.graphics.Color.rgb(66,133,244)).width(13f))
                val visible = if (route.size > 1) route else listOfNotNull(rider, pickup, dropoff)
                val fitKey = "${roadRoute?.points?.size}:${riderLat}:${riderLng}:${storeLat}:${deliveryLat}"
                if (view.tag != fitKey) {
                    view.tag = fitKey
                    view.post {
                        if (visible.size > 1) {
                            val bounds = LatLngBounds.builder().apply { visible.forEach(::include) }.build()
                            runCatching { ready.animateCamera(CameraUpdateFactory.newLatLngBounds(bounds, 100)) }
                        } else ready.animateCamera(CameraUpdateFactory.newLatLngZoom(rider, 16f))
                    }
                }
            }
        )
    }
}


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
                    Row { Text("Order #${order.displayOrderNo}", fontWeight = FontWeight.Bold, modifier=Modifier.weight(1f)); Text(money(order.total), fontWeight=FontWeight.Bold) }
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
                    if(order.status!="Delivered") OutlinedButton(onClick = { state.navigate(Screen.OrderDetail(order.id)) }, modifier = Modifier.fillMaxWidth()) { Text("View order details", color = AyooPink) }
                    if (order.trackingAvailable) {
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
    val codState=rememberCustomerCodState(state.walletAuthToken)
    var walletBalance by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(Unit) {
        if (state.isLoggedIn) state.refreshCustomerData()
        state.walletAuthToken?.let { token ->
            runCatching { AyooApiClient.walletRequest(token) }.getOrNull()?.let { wallet ->
                walletBalance = money(wallet.optLong("balance_cents") / 100.0)
            }
        }
    }
    LazyColumn(Modifier.fillMaxSize().background(Color(0xFFFFFBFE)), contentPadding = PaddingValues(10.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        item {
            Surface(shape=RoundedCornerShape(12.dp),color=Color.White,shadowElevation=2.dp) {
                Row(Modifier.fillMaxWidth().padding(11.dp),verticalAlignment = Alignment.CenterVertically) {
                    AyooProfilePhoto(user?.profilePhoto, 52.dp)
                    Spacer(Modifier.width(10.dp))
                    Column(Modifier.weight(1f)) {
                        Text(user?.name ?: "Guest Customer", fontSize=17.sp, fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
                        Text(user?.email ?: user?.phone ?: "Not signed in", color=MidGray,fontSize=12.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                        Text(
                            when { !state.isLoggedIn -> "Not signed in";codState.checking -> "Checking COD verification…";codState.eligible -> "COD verified";else -> "COD not verified · Tap to verify" },
                            color=if(codState.eligible)GoodGreen else MidGray,fontSize=11.sp,fontWeight=FontWeight.SemiBold,
                            modifier=Modifier.clickable(enabled=state.isLoggedIn&&!codState.eligible){state.navigate(Screen.CodVerification)}.padding(top=2.dp)
                        )
                    }
                    TextButton(onClick={state.navigate(if(state.isLoggedIn)Screen.EditProfile else Screen.Login)}){Text("Edit",color=AyooPink,fontWeight=FontWeight.Bold)}
                }
            }
        }
        item {
            Surface(Modifier.fillMaxWidth().clickable{state.navigate(if(state.isLoggedIn)Screen.Wallet else Screen.Login)},shape=RoundedCornerShape(12.dp),color=Color.White,shadowElevation=2.dp) {
                Row(Modifier.padding(11.dp),verticalAlignment=Alignment.CenterVertically) {
                    Icon(Icons.Filled.AccountBalanceWallet,null,tint=AyooPink,modifier=Modifier.size(29.dp));Spacer(Modifier.width(12.dp))
                    Text("AYOO Pay",color=AyooPink,fontWeight=FontWeight.Bold,modifier=Modifier.weight(1f))
                    Text(walletBalance ?: "Open wallet",color=GoodGreen,fontWeight=FontWeight.Bold);Spacer(Modifier.width(6.dp));Icon(Icons.Filled.KeyboardArrowRight,null,tint=MidGray)
                }
            }
        }
        item {
            Surface(shape=RoundedCornerShape(12.dp),color=Color.White,shadowElevation=2.dp) {
                Row(Modifier.fillMaxWidth().padding(11.dp),verticalAlignment=Alignment.Top) {
                    Icon(Icons.Filled.LocationOn,null,tint=AyooPink,modifier=Modifier.size(28.dp));Spacer(Modifier.width(11.dp))
                    Column(Modifier.weight(1f)){Text("Delivery address",fontWeight=FontWeight.Bold);Spacer(Modifier.height(4.dp));Text(state.defaultAddress.ifBlank{"Add your delivery address"},color=MidGray,fontSize=12.sp,maxLines=3,overflow=TextOverflow.Ellipsis)}
                    Text("Edit",color=AyooPink,fontSize=12.sp,fontWeight=FontWeight.Bold,modifier=Modifier.clickable{state.navigate(Screen.Addresses)}.padding(6.dp))
                }
            }
        }
        item { AccountAction("Favorites", Icons.Filled.Favorite) { state.navigate(Screen.Favorites) } }
        item { AccountAction("My orders", Icons.Filled.ShoppingBag) { state.navigate(Screen.Orders) } }
        item { AccountAction("News & Promotions", Icons.Filled.MenuBook) { state.navigate(if(state.isLoggedIn)Screen.News else Screen.Login) } }
        item { AccountAction("Notifications", Icons.Filled.Email) { state.navigate(if(state.isLoggedIn)Screen.NotificationHistory else Screen.Login) } }
        item { AccountAction("Notification settings", Icons.Filled.Tune) { state.navigate(if(state.isLoggedIn)Screen.NotificationSettings else Screen.Login) } }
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
    Surface(modifier=Modifier.fillMaxWidth().clickable(onClick=onClick), shape=RoundedCornerShape(11.dp), color=SoftGray) {
        Row(Modifier.padding(horizontal=12.dp,vertical=10.dp), verticalAlignment=Alignment.CenterVertically) { Icon(icon,null,tint=AyooPink,modifier=Modifier.size(25.dp)); Spacer(Modifier.width(10.dp)); Text(title,modifier=Modifier.weight(1f),fontWeight=FontWeight.SemiBold); Icon(Icons.Filled.KeyboardArrowRight,null,tint=MidGray) }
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
