package com.jcdevstudio.ayoocustomerapp.core.network

import android.util.Base64
import com.jcdevstudio.ayoocustomerapp.core.config.AppEnvironment
import com.jcdevstudio.ayoocustomerapp.model.CartLine
import com.jcdevstudio.ayoocustomerapp.model.OrderSummary
import com.jcdevstudio.ayoocustomerapp.model.Product
import com.jcdevstudio.ayoocustomerapp.model.Store
import com.jcdevstudio.ayoocustomerapp.model.StoreType
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.net.HttpURLConnection
import java.net.URL


data class CustomerUser(
    val id: Long,
    val name: String,
    val email: String?,
    val phone: String?,
    val profilePhoto: String? = null
)

data class AuthResult(val token: String, val user: CustomerUser)
data class GoogleEnrollment(val proof: String,val firstName: String,val lastName: String,val email: String)
data class GoogleAuthExchange(val auth: AuthResult?=null,val enrollment: GoogleEnrollment?=null)
data class OnlineOrderPayment(val reference:String,val redirectUrl:String?,val paid:Boolean)

data class CustomerProfile(
    val user: CustomerUser,
    val defaultAddress: String?,
    val defaultLatitude: Double?,
    val defaultLongitude: Double?
)


data class CustomerAddress(
    val id: Long,
    val label: String,
    val addressText: String,
    val latitude: Double,
    val longitude: Double,
    val isDefault: Boolean
)


data class CustomerServiceCity(
    val id: Long,
    val cityName: String,
    val displayName: String?,
    val centerLatitude: Double?,
    val centerLongitude: Double?
)

data class CustomerServiceAreaCheck(
    val available: Boolean,
    val cityName: String?,
    val displayName: String?,
    val message: String
)

data class CustomerStage2Data(
    val user: CustomerUser,
    val addresses: List<CustomerAddress>,
    val favoriteStoreIds: Set<String>,
    val favoriteProductIds: Set<String>,
    val recentSearches: List<String>
)

data class CustomerOrderItem(
    val productId: String?,
    val name: String,
    val unitPrice: Double,
    val quantity: Int,
    val lineTotal: Double,
    val available: Boolean,
    val imageUrl: String? = null,
    val configurationSummary: String? = null,
    val quantityDecimal: Double? = null
)

data class CustomerOrderTimelineStep(
    val status: String, val label: String, val completed: Boolean, val current: Boolean, val createdAt: String?
)

data class CustomerAssignedRider(
    val id: Long, val name: String, val phone: String?, val vehicleType: String?, val vehiclePlate: String?,
    val profilePhoto: String?, val rating: Double?, val reviews: Int
)

data class CustomerOrderDetail(
    val order: OrderSummary,
    val items: List<CustomerOrderItem>,
    val tipAmount: Double,
    val canCancel: Boolean,
    val canEdit: Boolean,
    val timeline: List<CustomerOrderTimelineStep>,
    val rider: CustomerAssignedRider?,
    val canReview: Boolean,
    val canConfirmReceipt: Boolean,
    val receiptStatus: String?,
    val receiptReason: String?,
    val reviewRating: Int?,
    val reviewComment: String?,
    val openIssues: Int,
    val cancellationReason: String?
)


data class GeoPoint(
    val latitude: Double,
    val longitude: Double
)

data class RiderTrackingInfo(
    val id: Long,
    val name: String,
    val phone: String?,
    val onlineStatus: String,
    val location: GeoPoint?,
    val lastLocationAt: String?,
    val locationFresh: Boolean
)

data class OrderTracking(
    val orderNo: String,
    val status: String,
    val statusLabel: String,
    val storeName: String,
    val storeAddress: String,
    val storeLocation: GeoPoint?,
    val deliveryAddress: String,
    val deliveryLocation: GeoPoint?,
    val rider: RiderTrackingInfo?,
    val liveRoute: RoadRoute?,
    val updatedAt: String,
    val riderCompletingPreviousDelivery: Boolean = false,
    val estimatedPickupSeconds: Int? = null,
    val dispatchNotice: String? = null,
    val sharedDeliveryEtaUtc: String? = null
)

data class OrderMessage(
    val id: Long,
    val senderName: String,
    val senderRole: String,
    val message: String,
    val createdAt: String,
    val isMine: Boolean,
    val imageUrl: String? = null
)

data class RoadRoute(
    val points: List<GeoPoint>,
    val distanceMeters: Double,
    val durationSeconds: Double,
    val approximate: Boolean = false
)


data class PabiliRequest(
    val id: Long,
    val requestNo: String,
    val status: String,
    val statusLabel: String,
    val paymentMethod: String,
    val paymentStatus: String,
    val buyFrom: String,
    val itemList: String,
    val pickup: GeoPoint,
    val deliveryAddress: String,
    val delivery: GeoPoint,
    val estimatedBudget: Double,
    val actualPurchaseAmount: Double?,
    val deliveryFee: Double,
    val total: Double,
    val notes: String?,
    val referenceImageUrl: String?,
    val receiptImageUrl: String?,
    val riderId: Long?,
    val riderName: String?,
    val riderPhone: String?,
    val riderLocation: GeoPoint?,
    val riderLocationFresh: Boolean,
    val createdAt: String,
    val updatedAt: String
)


data class PharmacyRequest(
    val id: Long,
    val requestNo: String,
    val status: String,
    val statusLabel: String,
    val paymentMethod: String,
    val paymentStatus: String,
    val requestedItems: String,
    val prescriptionImageUrl: String,
    val customerNotes: String?,
    val pharmacyMessage: String?,
    val customerResponse: String?,
    val availabilityNotes: String?,
    val quotedSubtotal: Double?,
    val deliveryFee: Double,
    val total: Double,
    val deliveryAddress: String,
    val delivery: GeoPoint,
    val pharmacyId: Long,
    val pharmacyName: String,
    val pharmacyAddress: String,
    val pharmacyLocation: GeoPoint?,
    val riderId: Long?,
    val riderName: String?,
    val riderPhone: String?,
    val riderLocation: GeoPoint?,
    val riderLocationFresh: Boolean,
    val createdAt: String,
    val updatedAt: String
)



data class HomeCategory(
    val key: String,
    val label: String,
    val fallback: String
)

data class HomeSlide(
    val id: String,
    val title: String,
    val imageUrl: String,
    val vendorId: String?,
    val kind: String
)

data class HomeDeal(
    val productId: String,
    val vendorId: String,
    val productName: String,
    val vendorName: String,
    val regularPrice: Double,
    val promoPrice: Double,
    val imageUrl: String?
)

data class HomePayload(
    val stores: List<Store>,
    val categories: List<HomeCategory>,
    val bannerImageUrl: String?,
    val slides: List<HomeSlide>,
    val slideIntervalMs: Long,
    val limitedDeals: List<HomeDeal>,
    val catalogMessage: String = "",
    val catalogDeliveryKm: Double = 7.0,
    val catalogPickupKm: Double = 3.0
)

data class SocialPost(
    val id: Long,
    val vendorId: Long,
    val vendorName: String,
    val vendorEmoji: String,
    val vendorProfilePhoto: String?,
    val productId: Long?,
    val productName: String?,
    val mediaType: String,
    val mediaMime: String,
    val caption: String,
    val likes: Int,
    val comments: Int,
    val shares: Int,
    val views: Int,
    val liked: Boolean,
    val following: Boolean,
    val createdAt: String
)

data class SocialComment(val id: Long, val name: String, val comment: String, val createdAt: String, val profilePhoto: String? = null)
data class SocialMedia(val bytes: ByteArray, val mimeType: String)
data class SocialLikeResult(val liked: Boolean, val likes: Int)


data class PricingQuote(
    val distanceKm: Double,
    val deliveryFee: Double,
    val purchaseSubtotal: Double,
    val discountAmount: Double,
    val promoCode: String?,
    val promoName: String?,
    val total: Double
)



data class CustomerGpsSnapshot(val latitude: Double, val longitude: Double, val recordedAt: Long, val accuracyMeters: Float? = null)

object AyooApiClient {
    @Volatile var customerGps: CustomerGpsSnapshot? = null
    private const val catalogCacheMs = 60_000L
    private val homeCache = mutableMapOf<String, Pair<Long, HomePayload>>()
    suspend fun updateLiveLocation(token: String, gps: CustomerGpsSnapshot): Unit = withContext(Dispatchers.IO) {
        val payload=JSONObject()
            .put("latitude",gps.latitude)
            .put("longitude",gps.longitude)
            .put("recorded_at",gps.recordedAt)
        gps.accuracyMeters?.let { payload.put("accuracy_meters",it) }
        request("POST","location/update.php",payload,token)
    }
    suspend fun clearLiveLocation(token: String): Unit = withContext(Dispatchers.IO) {
        request("POST","location/update.php",JSONObject().put("active",false),token)
    }
    suspend fun customerIdentityStatus(token: String): String = withContext(Dispatchers.IO) {
        request("GET", "customer/identity.php", token = token).optJSONObject("data")?.optString("status", "missing") ?: "missing"
    }

    suspend fun submitCustomerIdentity(token: String, front: ByteArray, back: ByteArray, selfie: ByteArray): String = withContext(Dispatchers.IO) {
        val body=JSONObject()
            .put("id_front_base64",Base64.encodeToString(front,Base64.NO_WRAP))
            .put("id_back_base64",Base64.encodeToString(back,Base64.NO_WRAP))
            .put("selfie_with_id_base64",Base64.encodeToString(selfie,Base64.NO_WRAP))
        request("POST","customer/identity.php",body,token).optJSONObject("data")?.optString("status","pending") ?: "pending"
    }

    suspend fun loadServiceCities(): List<CustomerServiceCity> = withContext(Dispatchers.IO) {
        val json = request("GET", "service-areas.php?role=customer&fresh=${System.currentTimeMillis()}")
        val arr = json.optJSONObject("data")?.optJSONArray("cities") ?: JSONArray()
        buildList {
            for (i in 0 until arr.length()) {
                val c = arr.optJSONObject(i) ?: continue
                val lat = c.optDouble("center_latitude", Double.NaN).takeIf { it.isFinite() }
                val lng = c.optDouble("center_longitude", Double.NaN).takeIf { it.isFinite() }
                add(
                    CustomerServiceCity(
                        id = c.optLong("id"),
                        cityName = c.optString("city_name"),
                        displayName = c.optString("display_name").takeIf { it.isNotBlank() && it != "null" },
                        centerLatitude = lat,
                        centerLongitude = lng
                    )
                )
            }
        }
    }

    suspend fun checkServiceArea(latitude: Double, longitude: Double): CustomerServiceAreaCheck = withContext(Dispatchers.IO) {
        val json = request(
            "GET",
            "service-areas.php?role=customer&lat=$latitude&lng=$longitude&fresh=${System.currentTimeMillis()}"
        )
        val data = json.optJSONObject("data") ?: JSONObject()
        val city = data.optJSONObject("city")
        CustomerServiceAreaCheck(
            available = data.optBoolean("available", false),
            cityName = city?.optString("city_name")?.takeIf { it.isNotBlank() && it != "null" },
            displayName = city?.optString("display_name")?.takeIf { it.isNotBlank() && it != "null" },
            message = data.optString("message", "AYOO is not available at this location yet.")
        )
    }

    suspend fun googleAvailable(): Boolean = withContext(Dispatchers.IO) {request("GET","auth/google/status.php").getJSONObject("data").optBoolean("available")}
    suspend fun beginGoogle(challenge: String): String = withContext(Dispatchers.IO) {
        request("POST","auth/google/begin.php",JSONObject().put("channel","android").put("code_challenge",challenge)).getJSONObject("data").getString("authorization_url")
    }
    suspend fun exchangeGoogle(code: String,verifier: String): GoogleAuthExchange = withContext(Dispatchers.IO) {
        val response=request("POST","auth/google/exchange.php",JSONObject().put("code",code).put("code_verifier",verifier))
        val data=response.getJSONObject("data")
        if(data.optBoolean("registration_required")) GoogleAuthExchange(enrollment=GoogleEnrollment(data.getString("google_registration_token"),data.optString("first_name"),data.optString("last_name"),data.getString("email")))
        else GoogleAuthExchange(auth=parseAuth(response))
    }
    suspend fun loginWithGoogle(idToken: String): GoogleAuthExchange = withContext(Dispatchers.IO) {
        val response=request("POST", "auth/google/android.php", JSONObject().put("id_token", idToken).put("role", "customer"))
        val data=response.getJSONObject("data")
        if(data.optBoolean("registration_required")) GoogleAuthExchange(enrollment=GoogleEnrollment(data.getString("google_registration_token"),data.optString("first_name"),data.optString("last_name"),data.getString("email")))
        else GoogleAuthExchange(auth=parseAuth(response))
    }

    suspend fun removeRecentSearch(token: String,query: String) = withContext(Dispatchers.IO) {
        request("DELETE","customer/searches.php",JSONObject().put("query",query),token);Unit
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
        googleRegistrationToken: String? = null
    ): AuthResult = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("name", name)
            .put("email", email)
            .put("phone", phone)
            .put("password", password)
            .put("address", address)
            .put("latitude", latitude)
            .put("longitude", longitude)
            .put("birth_date", birthDate)
        if(!googleRegistrationToken.isNullOrBlank())body.put("google_registration_token",googleRegistrationToken)
        parseAuth(request("POST", "auth/register.php", body))
    }

    suspend fun login(identifier: String, password: String): AuthResult = withContext(Dispatchers.IO) {
        val body = JSONObject().put("identifier", identifier).put("password", password)
        parseAuth(request("POST", "auth/login.php", body))
    }

    suspend fun logout(token: String) = withContext(Dispatchers.IO) {
        request("POST", "auth/logout.php", JSONObject(), token)
        Unit
    }

    suspend fun loadProfile(token: String): CustomerProfile = withContext(Dispatchers.IO) {
        val json = request("GET", "me.php", token = token)
        val data = json.optJSONObject("data") ?: throw ApiException("Invalid profile response.")
        val user = data.optJSONObject("user") ?: throw ApiException("User data is missing.")
        val addresses = data.optJSONArray("addresses")
        var defaultAddress: String? = null
        var defaultLatitude: Double? = null
        var defaultLongitude: Double? = null
        if (addresses != null) {
            for (i in 0 until addresses.length()) {
                val address = addresses.optJSONObject(i) ?: continue
                val text = address.optString("address_text").trim()
                if (text.isBlank()) continue
                if (defaultAddress == null || address.optInt("is_default", 0) == 1) {
                    defaultAddress = text
                    defaultLatitude = address.optDouble("latitude", Double.NaN).takeIf { it.isFinite() }
                    defaultLongitude = address.optDouble("longitude", Double.NaN).takeIf { it.isFinite() }
                    if (address.optInt("is_default", 0) == 1) break
                }
            }
        }
        CustomerProfile(
            user = CustomerUser(
                id = user.optLong("id"),
                name = user.optString("name"),
                email = user.optString("email").takeIf { it.isNotBlank() && it != "null" },
                phone = user.optString("phone").takeIf { it.isNotBlank() && it != "null" },
                profilePhoto = user.optString("profile_photo").takeIf { it.isNotBlank() && it != "null" }
            ),
            defaultAddress = defaultAddress,
            defaultLatitude = defaultLatitude,
            defaultLongitude = defaultLongitude
        )
    }

    suspend fun loadBranchHours(): Map<String, Pair<Boolean?, String>> = withContext(Dispatchers.IO) {
        val rows=request("GET", "brands/hours.php").optJSONObject("data")?.optJSONArray("stores")
        buildMap {
            if(rows!=null) for(i in 0 until rows.length()) {
                val row=rows.getJSONObject(i)
                put(row.optString("id"), Pair(if(row.isNull("operating_is_open")) null else row.optBoolean("operating_is_open"),row.optString("operating_label")))
            }
        }
    }

    suspend fun loadHome(token: String? = null, deliveryLatitude: Double? = null, deliveryLongitude: Double? = null, pabili: Boolean = false, forceRefresh: Boolean = false, storeId: String? = null, searchQuery: String? = null, cacheWriter: ((String) -> Unit)? = null): HomePayload = withContext(Dispatchers.IO) {
        val cacheKey="${if(pabili) "pabili" else "home"}:${storeId ?: "all"}:${searchQuery ?: ""}:${deliveryLatitude ?: "none"}:${deliveryLongitude ?: "none"}"
        val now=System.currentTimeMillis()
        if (!forceRefresh) {
            synchronized(homeCache) { homeCache[cacheKey] }
                ?.takeIf { now-it.first < catalogCacheMs }
                ?.second
                ?.let { return@withContext it }
        }
        val locationQuery = if (deliveryLatitude != null && deliveryLongitude != null && deliveryLatitude.isFinite() && deliveryLongitude.isFinite()) "&delivery_latitude=$deliveryLatitude&delivery_longitude=$deliveryLongitude" else ""
        val detailQuery = storeId?.takeIf { it.isNotBlank() }?.let { "&store_id=${java.net.URLEncoder.encode(it, "UTF-8")}" } ?: ""
        val searchPart = searchQuery?.trim()?.takeIf { it.isNotBlank() }?.let { "&search=${java.net.URLEncoder.encode(it,"UTF-8")}" } ?: ""
        val compactQuery = if (!pabili && storeId.isNullOrBlank()) "&compact=1" else ""
        val json = request("GET", "${if(pabili) "pabili/catalog.php" else "home.php"}?client=android$compactQuery$detailQuery$searchPart$locationQuery", token = token)
        val data = json.optJSONObject("data") ?: JSONObject()
        if (!pabili && storeId.isNullOrBlank() && searchQuery.isNullOrBlank()) cacheWriter?.invoke(data.toString())
        val payload=parseHomePayload(data)
        synchronized(homeCache) { homeCache[cacheKey]=System.currentTimeMillis() to payload }
        payload
    }

    fun parseCachedHome(raw: String): HomePayload = parseHomePayload(JSONObject(raw))

    private fun parseHomePayload(data: JSONObject): HomePayload {
        val arr = data.optJSONArray("stores")
        val stores = buildList {
            if (arr != null) for (i in 0 until arr.length()) {
                val s = arr.getJSONObject(i)
                val storeId = s.optString("id")
                val productsJson = s.optJSONArray("products")
                val products = buildList {
                    if (productsJson != null) {
                        for (j in 0 until productsJson.length()) {
                            val p = productsJson.getJSONObject(j)
                            add(
                                Product(
                                    id = p.optString("id"), storeId = p.optString("store_id", storeId),
                                    name = p.optString("name"), description = p.optString("description"),
                                    price = p.optDouble("price", 0.0), emoji = p.optString("emoji", "🛍️"), category = p.optString("category", "All"),
                                    regularPrice = p.optDouble("regular_price", p.optDouble("price", 0.0)),
                                    promoPrice = if (p.has("promo_price") && !p.isNull("promo_price")) p.optDouble("promo_price") else null,
                                    stockQuantity = if (p.has("stock_quantity") && !p.isNull("stock_quantity")) p.optInt("stock_quantity") else null,
                                    isAvailable = p.optBoolean("is_available", true),
                                    isPopular = p.optBoolean("is_popular", false),
                                    imageUrl = p.optString("image_url").takeIf { it.isNotBlank() && it != "null" },
                                    productType = p.optString("product_type", "simple"), serviceType = p.optString("service_type", "food"),
                                    catalogVersion = p.optInt("catalog_version", 1), requiresConfiguration = p.optBoolean("requires_configuration", false),
                                    saleUnit = p.optString("sale_unit", "piece")
                                )
                            )
                        }
                    }
                }
                val categoriesJson = s.optJSONArray("categories")
                val categories = buildList {
                    if (categoriesJson != null) for (j in 0 until categoriesJson.length()) add(categoriesJson.optString(j))
                    if (isEmpty()) add("All")
                }
                val type = when (s.optString("type").lowercase()) { "mart", "grocery" -> StoreType.MART; "pharmacy" -> StoreType.PHARMACY; "other" -> StoreType.OTHER; else -> StoreType.FOOD }
                add(
                    Store(
                        brandSlug = s.optString("brand_slug").takeIf { it.isNotBlank() && it != "null" },
                        brandName = s.optString("brand_name"), branchName = s.optString("branch_name"),
                        branchRecommended = s.optBoolean("branch_recommended", true),
                        branchEligible = s.optBoolean("branch_eligible", true), branchMessage = s.optString("branch_message"),
                        branchRouteKm = s.optDouble("branch_route_km", Double.NaN).takeIf { it.isFinite() },
                        fulfillmentMode = s.optString("fulfillment_mode", "partner_vendor"),
                        sandboxModel2 = s.optBoolean("sandbox_model2", false),
                        catalogSource = s.optString("catalog_source")=="pabili",catalogBranchKey=s.optString("catalog_branch_key"),
                        operatingIsOpen = if(s.has("operating_is_open")&&!s.isNull("operating_is_open")) s.optBoolean("operating_is_open") else null,
                        operatingLabel = s.optString("operating_label"),
                        id = storeId, name = s.optString("name"), type = type, subtitle = s.optString("subtitle"),
                        deliveryMinutes = s.optString("delivery_minutes", "20-30 mins"), rating = s.optDouble("rating", 4.8), emoji = s.optString("emoji", "🛍️"),
                        categories = categories, products = products,
                        latitude = s.optDouble("latitude", Double.NaN).takeIf { it.isFinite() }, longitude = s.optDouble("longitude", Double.NaN).takeIf { it.isFinite() },
                        address = s.optString("address"), isOpen = s.optBoolean("is_open", true),
                        openingTime = s.optString("opening_time").takeIf { it.isNotBlank() && it != "null" }, closingTime = s.optString("closing_time").takeIf { it.isNotBlank() && it != "null" },
                        minimumOrder = s.optDouble("minimum_order", 0.0), preparationMinutes = s.optInt("preparation_minutes", 20),
                        imageUrl = s.optString("image_url").takeIf { it.isNotBlank() && it != "null" },
                        logoUrl = s.optString("logo_url").takeIf { it.isNotBlank() && it != "null" },
                        bannerUrl = s.optString("banner_url").takeIf { it.isNotBlank() && it != "null" },
                        posterUrl = s.optString("poster_url").takeIf { it.isNotBlank() && it != "null" }
                    )
                )
            }
        }
        val categoryArray = data.optJSONArray("shop_categories")
        val categories = buildList {
            if (categoryArray != null) for (i in 0 until categoryArray.length()) {
                val c = categoryArray.optJSONObject(i) ?: continue
                add(HomeCategory(c.optString("key"), c.optString("label"), c.optString("fallback", "🛍️")))
            }
        }
        val slideArray = data.optJSONArray("home_slides")
        val slides = buildList {
            if (slideArray != null) for (i in 0 until slideArray.length()) {
                val slide=slideArray.optJSONObject(i) ?: continue
                val image=slide.optString("image_url").takeIf { it.isNotBlank() && it!="null" } ?: continue
                add(HomeSlide(slide.optString("id","slide-$i"),slide.optString("title"),image,slide.optString("vendor_id").takeIf { it.isNotBlank()&&it!="null" },slide.optString("kind","custom")))
            }
        }
        val dealArray = data.optJSONArray("limited_deals")
        val deals = buildList {
            if (dealArray != null) for (i in 0 until dealArray.length()) {
                val d = dealArray.optJSONObject(i) ?: continue
                add(HomeDeal(
                    productId=d.optString("product_id"), vendorId=d.optString("vendor_id"), productName=d.optString("product_name"), vendorName=d.optString("vendor_name"),
                    regularPrice=d.optDouble("regular_price"), promoPrice=d.optDouble("promo_price"), imageUrl=d.optString("image_url").takeIf { it.isNotBlank() && it != "null" }
                ))
            }
        }
        return HomePayload(stores, categories, data.optString("banner_image_url").takeIf { it.isNotBlank() && it != "null" }, slides, data.optLong("home_slider_interval_ms",6000L).coerceIn(3000L,15000L), deals,data.optString("message"),data.optJSONObject("limits")?.optDouble("delivery_km",7.0)?:7.0,data.optJSONObject("limits")?.optDouble("pickup_km",3.0)?:3.0)
    }

    suspend fun recordStoreVisit(token: String, vendorId: String) = withContext(Dispatchers.IO) {
        request("POST","customer/store-visit.php",JSONObject().put("vendor_id",vendorId.toLongOrNull() ?: 0L),token)
        Unit
    }

    suspend fun createOrder(
        token: String,
        cart: List<CartLine>,
        deliveryAddress: String,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        paymentMethod: String,
        notes: String,
        promoCode: String = "",
        tipAmount: Double = 0.0,
        preapprovedAlternativesJson: String = "{}",
        replacementPreference: String = "ask_first",
        requestKey: String = java.util.UUID.randomUUID().toString()
    ): OrderSummary = withContext(Dispatchers.IO) {
        if (cart.isEmpty()) throw ApiException("Your cart is empty.")
        val vendorId = cart.first().product.storeId
        if (cart.any { it.product.storeId != vendorId }) {
            throw ApiException("Please order from one store at a time.")
        }

        val items = JSONArray()
        cart.forEach { line ->
            items.put(catalogCartItem(line))
        }

        val body = JSONObject()
            .put("request_key", requestKey)
            .put("preapproved_alternatives", JSONObject(preapprovedAlternativesJson))
            .put("replacement_preference", replacementPreference)
            .put("vendor_id", vendorId)
            .put("delivery_address", deliveryAddress.trim())
            .put("delivery_latitude", deliveryLatitude)
            .put("delivery_longitude", deliveryLongitude)
            .put("payment_method", paymentMethod)
            .put("notes", notes.trim())
            .put("promo_code", promoCode.trim())
            .put("tip_amount", tipAmount)
            .put("items", items)

        val json = request("POST", "orders/create.php", body, token)
        val order = json.optJSONObject("data")?.optJSONObject("order")
            ?: throw ApiException("Order data is missing.")
        parseOrder(order)
    }

    suspend fun startOnlineOrderPayment(token:String,cart:List<CartLine>,deliveryAddress:String,deliveryLatitude:Double,deliveryLongitude:Double,paymentMethod:String,quotedTotal:Double,requestKey:String):OnlineOrderPayment = withContext(Dispatchers.IO) {
        val items=JSONArray();cart.forEach{items.put(catalogCartItem(it))}
        val startBody=JSONObject().put("items",items).put("delivery_address",deliveryAddress.trim()).put("delivery_latitude",deliveryLatitude).put("delivery_longitude",deliveryLongitude).put("quoted_total",quotedTotal).put("checkout_request_id",requestKey).put("payment_method",paymentMethod).put("fulfillment_method","delivery")
        customerGps?.let { startBody.put("customer_latitude",it.latitude).put("customer_longitude",it.longitude).put("customer_location_at",it.recordedAt) }
        val session=request("POST","browser/payments/start.php",startBody,token).getJSONObject("data")
        if(paymentMethod=="gcash") {
            val authorized=request("POST","browser/payments/authorize.php",JSONObject().put("reference",session.getString("checkout_ref")).put("channel","android"),token).getJSONObject("data")
            return@withContext OnlineOrderPayment(session.getString("checkout_ref"),authorized.optString("redirect_url").takeIf{it.isNotBlank()},authorized.optString("status")=="succeeded")
        }
        val publicKey=session.getString("public_key");val intentId=session.getString("payment_intent_id");val clientKey=session.getString("client_key");val ref=session.getString("checkout_ref")
        val methodAttrs=JSONObject().put("type",session.getString("paymongo_payment_method_type"));session.optString("bank_code").takeIf{it.isNotBlank()&&it!="null"}?.let{methodAttrs.put("details",JSONObject().put("bank_code",it))}
        val paymentMethodJson=paymongoPublicPost("https://api.paymongo.com/v1/payment_methods",publicKey,JSONObject().put("data",JSONObject().put("attributes",methodAttrs)))
        val paymentMethodId=paymentMethodJson.getJSONObject("data").getString("id")
        val attachAttrs=JSONObject().put("payment_method",paymentMethodId).put("client_key",clientKey).put("return_url",session.getString("return_url"))
        val attached=paymongoPublicPost("https://api.paymongo.com/v1/payment_intents/${java.net.URLEncoder.encode(intentId,"UTF-8")}/attach",publicKey,JSONObject().put("data",JSONObject().put("attributes",attachAttrs)))
        val attrs=attached.getJSONObject("data").getJSONObject("attributes");val status=attrs.optString("status")
        val redirect=attrs.optJSONObject("next_action")?.optJSONObject("redirect")?.optString("url")?.takeIf{it.isNotBlank()}
        if(status!="succeeded"&&redirect==null)throw ApiException(attrs.optJSONObject("last_payment_error")?.optString("message")?.takeIf{it.isNotBlank()}?:"The payment provider did not return an authorization page.")
        OnlineOrderPayment(ref,redirect,status=="succeeded")
    }

    suspend fun loadProductConfiguration(productId: String): JSONObject = withContext(Dispatchers.IO) {
        request("GET", "products/detail.php?id="+java.net.URLEncoder.encode(productId,"UTF-8")).getJSONObject("data")
    }

    suspend fun quoteProductConfiguration(body: JSONObject): JSONObject = withContext(Dispatchers.IO) {
        request("POST", "products/configure-quote.php", body).getJSONObject("data")
    }

    private fun catalogCartItem(line: CartLine): JSONObject {
        if(line.product.id.startsWith("custom:"))return JSONObject()
            .put("custom_item",true)
            .put("name",line.product.name)
            .put("estimated_unit_price",line.product.price)
            .put("quantity",line.quantity)
        return JSONObject().put("product_id",line.product.id).put("quantity",line.quantity)
            .put("variant_id",line.variantId ?: JSONObject.NULL)
            .put("modifier_selections",runCatching{JSONArray(line.modifierSelectionsJson)}.getOrDefault(JSONArray()))
            .put("bundle_selections",runCatching{JSONArray(line.bundleSelectionsJson)}.getOrDefault(JSONArray()))
            .put("catalog_version",line.catalogVersion ?: line.product.catalogVersion)
    }

    suspend fun resumeGcashOrderPayment(token:String,reference:String):OnlineOrderPayment = withContext(Dispatchers.IO) {
        val data=request("POST","browser/payments/authorize.php",JSONObject().put("reference",reference).put("channel","android"),token).getJSONObject("data")
        OnlineOrderPayment(reference,data.optString("redirect_url").takeIf{it.isNotBlank()},data.optString("status")=="succeeded")
    }

    suspend fun checkOnlineOrderPayment(token:String,reference:String):Boolean = withContext(Dispatchers.IO) {
        request("GET","browser/payments/status.php?ref="+java.net.URLEncoder.encode(reference,"UTF-8"),token=token).getJSONObject("data").optBoolean("paid",false)
    }

    private fun paymongoPublicPost(url:String,publicKey:String,body:JSONObject):JSONObject {
        val connection=(URL(url).openConnection() as HttpURLConnection).apply{requestMethod="POST";connectTimeout=15_000;readTimeout=20_000;setRequestProperty("Accept","application/json");setRequestProperty("Content-Type","application/json");setRequestProperty("Authorization","Basic "+Base64.encodeToString("$publicKey:".toByteArray(),Base64.NO_WRAP));doInput=true;doOutput=true}
        connection.outputStream.bufferedWriter(Charsets.UTF_8).use{it.write(body.toString())};val status=connection.responseCode;val stream=if(status in 200..299)connection.inputStream else connection.errorStream;val text=stream?.bufferedReader(Charsets.UTF_8)?.use{it.readText()}.orEmpty();connection.disconnect();val json=runCatching{JSONObject(text)}.getOrElse{JSONObject()};if(status !in 200..299){val detail=json.optJSONArray("errors")?.optJSONObject(0)?.optString("detail")?.takeIf{it.isNotBlank()}?:"Unable to start the selected online payment.";throw ApiException(detail)};return json
    }

    suspend fun cartRecoveries(token: String): JSONArray = withContext(Dispatchers.IO) {
        request("GET","customer/cart-recoveries.php",token=token).optJSONObject("data")?.optJSONArray("recoveries") ?: JSONArray()
    }
    suspend fun acknowledgeCartRecovery(token: String, orderId: Long) = withContext(Dispatchers.IO) {
        request("POST","customer/cart-recoveries.php",JSONObject().put("action","ack").put("order_id",orderId),token)
    }
    suspend fun loadOrders(token: String): List<OrderSummary> = withContext(Dispatchers.IO) {
        val json = request("GET", "orders/index.php", token = token)
        val arr = json.optJSONObject("data")?.optJSONArray("orders") ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val order = arr.optJSONObject(i) ?: continue
                add(parseOrder(order))
            }
        }
    }



    suspend fun loadCustomerStage2(token: String): CustomerStage2Data = withContext(Dispatchers.IO) {
        val json = request("GET", "customer/dashboard.php", token = token)
        val data = json.optJSONObject("data") ?: throw ApiException("Customer data is missing.")
        val user = data.optJSONObject("user") ?: throw ApiException("Customer profile is missing.")
        val addressesJson = data.optJSONArray("addresses") ?: JSONArray()
        val addresses = buildList {
            for (i in 0 until addressesJson.length()) {
                val a = addressesJson.optJSONObject(i) ?: continue
                val lat = a.optDouble("latitude", Double.NaN)
                val lng = a.optDouble("longitude", Double.NaN)
                if (!lat.isFinite() || !lng.isFinite()) continue
                add(CustomerAddress(
                    id = a.optLong("id"),
                    label = a.optString("label", "Home"),
                    addressText = a.optString("address_text"),
                    latitude = lat,
                    longitude = lng,
                    isDefault = a.optBoolean("is_default", false)
                ))
            }
        }
        fun idSet(name: String): Set<String> {
            val arr = data.optJSONArray(name) ?: JSONArray()
            return buildSet { for (i in 0 until arr.length()) add(arr.optString(i)) }
        }
        val recent = buildList {
            val arr = data.optJSONArray("recent_searches") ?: JSONArray()
            for (i in 0 until arr.length()) arr.optString(i).takeIf { it.isNotBlank() }?.let(::add)
        }
        CustomerStage2Data(
            user = CustomerUser(user.optLong("id"), user.optString("name"), user.optString("email").takeIf { it.isNotBlank() && it != "null" }, user.optString("phone").takeIf { it.isNotBlank() && it != "null" }, user.optString("profile_photo").takeIf { it.isNotBlank() && it != "null" }),
            addresses = addresses,
            favoriteStoreIds = idSet("favorite_store_ids"),
            favoriteProductIds = idSet("favorite_product_ids"),
            recentSearches = recent
        )
    }

    suspend fun updateCustomerProfile(token: String, name: String, email: String, phone: String): CustomerUser = withContext(Dispatchers.IO) {
        val json = request("POST", "customer/profile.php", JSONObject().put("name", name).put("email", email).put("phone", phone), token)
        val u = json.optJSONObject("data")?.optJSONObject("user") ?: throw ApiException("Updated profile is missing.")
        CustomerUser(u.optLong("id"), u.optString("name"), u.optString("email").takeIf { it.isNotBlank() && it != "null" }, u.optString("phone").takeIf { it.isNotBlank() && it != "null" }, u.optString("profile_photo").takeIf { it.isNotBlank() && it != "null" })
    }

    suspend fun saveAddress(token: String, address: CustomerAddress): CustomerAddress = withContext(Dispatchers.IO) {
        val body = JSONObject().put("id", address.id).put("label", address.label).put("address_text", address.addressText)
            .put("latitude", address.latitude).put("longitude", address.longitude).put("is_default", address.isDefault)
        val json = request("POST", "customer/addresses/save.php", body, token)
        val a = json.optJSONObject("data")?.optJSONObject("address") ?: throw ApiException("Saved address is missing.")
        CustomerAddress(a.optLong("id"), a.optString("label"), a.optString("address_text"), a.optDouble("latitude"), a.optDouble("longitude"), a.optBoolean("is_default"))
    }

    suspend fun deleteAddress(token: String, id: Long) = withContext(Dispatchers.IO) {
        request("POST", "customer/addresses/delete.php", JSONObject().put("id", id), token); Unit
    }

    suspend fun toggleFavorite(token: String, type: String, targetId: String): Boolean = withContext(Dispatchers.IO) {
        val json = request("POST", "customer/favorites/toggle.php", JSONObject().put("type", type).put("target_id", targetId.toLongOrNull() ?: 0L), token)
        json.optJSONObject("data")?.optBoolean("favorite", false) ?: false
    }

    suspend fun saveRecentSearch(token: String, query: String) = withContext(Dispatchers.IO) {
        request("POST", "customer/searches.php", JSONObject().put("query", query), token); Unit
    }

    suspend fun loadOrderDetail(token: String, orderNo: String): CustomerOrderDetail = withContext(Dispatchers.IO) {
        val encoded = java.net.URLEncoder.encode(orderNo, Charsets.UTF_8.name())
        val json = request("GET", "customer/orders/detail.php?order_no=$encoded", token = token)
        val data = json.optJSONObject("data") ?: throw ApiException("Order details are missing.")
        val order = data.optJSONObject("order") ?: throw ApiException("Order is missing.")
        val itemsJson = data.optJSONArray("items") ?: JSONArray()
        val items = buildList {
            for (i in 0 until itemsJson.length()) {
                val item = itemsJson.optJSONObject(i) ?: continue
                add(CustomerOrderItem(
                    productId = if (item.has("product_id") && !item.isNull("product_id")) item.optString("product_id") else null,
                    name = item.optString("name"), unitPrice = item.optDouble("unit_price"), quantity = item.optInt("quantity", 1),
                    lineTotal = item.optDouble("line_total"), available = item.optBoolean("available", false),
                    imageUrl = item.optString("image_url").takeIf { it.isNotBlank() && it != "null" },
                    configurationSummary = item.optString("configuration_summary").takeIf{it.isNotBlank()&&it!="null"},
                    quantityDecimal = if(item.isNull("quantity_decimal"))null else item.optDouble("quantity_decimal")
                ))
            }
        }
        val review = data.optJSONObject("review")
        val receipt = data.optJSONObject("receipt")
        val issues = data.optJSONArray("issues")
        val timelineJson = data.optJSONArray("timeline") ?: JSONArray()
        val timeline = buildList { for (i in 0 until timelineJson.length()) { val t = timelineJson.optJSONObject(i) ?: continue; add(CustomerOrderTimelineStep(t.optString("status"), t.optString("label"), t.optBoolean("completed"), t.optBoolean("current"), t.optString("created_at").takeIf { it.isNotBlank() && it != "null" })) } }
        val riderJson = data.optJSONObject("rider")
        val rider = riderJson?.let { CustomerAssignedRider(it.optLong("id"), it.optString("name", "AYOO Rider"), null, it.optString("vehicle_type").takeIf { v -> v.isNotBlank() && v != "null" }, it.optString("vehicle_plate").takeIf { v -> v.isNotBlank() && v != "null" }, it.optString("profile_photo").takeIf { v -> v.isNotBlank() && v != "null" }, if (it.has("rating") && !it.isNull("rating")) it.optDouble("rating") else null, it.optInt("reviews")) }
        CustomerOrderDetail(
            order = parseOrder(order), items = items, tipAmount = order.optDouble("tip_amount", 0.0), canCancel = data.optBoolean("can_cancel"), canEdit = data.optBoolean("can_edit"), timeline = timeline, rider = rider, canReview = data.optBoolean("can_review"),
            canConfirmReceipt = data.optBoolean("can_confirm_receipt"), receiptStatus = receipt?.optString("status")?.takeIf { it.isNotBlank() && it != "null" }, receiptReason = receipt?.optString("reason")?.takeIf { it.isNotBlank() && it != "null" },
            reviewRating = review?.optInt("rating"), reviewComment = review?.optString("comment"), openIssues = issues?.length() ?: 0,
            cancellationReason = data.optString("cancellation_reason").takeIf { it.isNotBlank() && it != "null" }
        )
    }

    suspend fun cancelOrder(token: String, orderNo: String, reason: String) = withContext(Dispatchers.IO) {
        request("POST", "customer/orders/cancel.php", JSONObject().put("order_no", orderNo).put("reason", reason), token); Unit
    }

    suspend fun editOrder(token: String, orderNo: String, items: List<Pair<String, Int>>, tipAmount: Double) = withContext(Dispatchers.IO) {
        val arr = JSONArray(); items.filter { it.second > 0 }.forEach { (id, qty) -> arr.put(JSONObject().put("product_id", id.toLongOrNull() ?: 0L).put("quantity", qty)) }
        request("POST", "customer/orders/edit.php", JSONObject().put("order_no", orderNo).put("items", arr).put("tip_amount", tipAmount), token); Unit
    }

    suspend fun submitOrderReview(token: String, orderNo: String, rating: Int, comment: String) = withContext(Dispatchers.IO) {
        request("POST", "customer/orders/review.php", JSONObject().put("order_no", orderNo).put("rating", rating).put("comment", comment), token); Unit
    }

    suspend fun confirmOrderReceipt(token: String, orderNo: String, action: String, rating: Int = 0, reason: String = "", note: String = "") = withContext(Dispatchers.IO) {
        request("POST", "customer/orders/receipt.php", JSONObject().put("order_no", orderNo).put("action", action).put("rating", rating).put("reason", reason).put("note", note), token); Unit
    }

    suspend fun submitOrderIssue(token: String, orderNo: String, category: String, message: String) = withContext(Dispatchers.IO) {
        request("POST", "customer/orders/issue.php", JSONObject().put("order_no", orderNo).put("category", category).put("message", message), token); Unit
    }

    suspend fun orderNumberForCall(token: String, orderId: Long): String = withContext(Dispatchers.IO) {
        request("GET", "orders/messages.php?order_id=$orderId", token=token).getJSONObject("data").getString("order_no")
    }

    suspend fun loadOrderMessages(token: String, orderNo: String, byId: Boolean = false): List<OrderMessage> = withContext(Dispatchers.IO) {
        val encoded = java.net.URLEncoder.encode(orderNo, Charsets.UTF_8.name())
        val json = request("GET", "orders/messages.php?${if (byId) "order_id" else "order_no"}=$encoded", token = token)
        parseOrderMessages(json)
    }

    suspend fun sendOrderMessage(token: String, orderNo: String, message: String, byId: Boolean = false): List<OrderMessage> = withContext(Dispatchers.IO) {
        val json = request(
            "POST",
            "orders/messages.php",
            JSONObject().put(if (byId) "order_id" else "order_no", orderNo).put("message", message.trim()),
            token
        )
        parseOrderMessages(json)
    }

    suspend fun sendOrderImageMessage(
        token: String,
        orderNo: String,
        webpBytes: ByteArray,
        caption: String = "",
        byId: Boolean = false
    ): List<OrderMessage> = withContext(Dispatchers.IO) {
        val json = request(
            "POST",
            "orders/messages.php",
            JSONObject()
                .put(if (byId) "order_id" else "order_no", orderNo)
                .put("message", caption.trim())
                .put("image_webp_base64", Base64.encodeToString(webpBytes, Base64.NO_WRAP)),
            token
        )
        parseOrderMessages(json)
    }

    private fun parseOrderMessages(json: JSONObject): List<OrderMessage> {
        val arr = json.optJSONObject("data")?.optJSONArray("messages") ?: return emptyList()
        return buildList {
            for (i in 0 until arr.length()) {
                val m = arr.optJSONObject(i) ?: continue
                add(
                    OrderMessage(
                        id = m.optLong("id"),
                        senderName = m.optString("sender_name", "AYOO"),
                        senderRole = m.optString("sender_role"),
                        message = m.optString("message"),
                        createdAt = m.optString("created_at"),
                        isMine = m.optBoolean("is_mine", false),
                        imageUrl = if (m.isNull("image_url")) null else m.optString("image_url").takeIf { it.isNotBlank() && it != "null" }
                    )
                )
            }
        }
    }

    suspend fun loadRoadRoute(stops: List<GeoPoint>): RoadRoute = withContext(Dispatchers.IO) {
        if (stops.size < 2) throw ApiException("At least two map points are required.")

        val coordinates = stops.joinToString(";") { "${it.longitude},${it.latitude}" }
        val url = URL(
            "https://router.project-osrm.org/route/v1/driving/$coordinates" +
                "?overview=full&geometries=geojson&steps=false"
        )
        val connection = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            connectTimeout = 10_000
            readTimeout = 15_000
            setRequestProperty("Accept", "application/json")
            setRequestProperty("User-Agent", "AYOO/1.0 (com.jcdevstudio.ayoocustomerapp)")
            doInput = true
        }

        val status = connection.responseCode
        val stream = if (status in 200..299) connection.inputStream else connection.errorStream
        val text = if (stream != null) {
            BufferedReader(InputStreamReader(stream, Charsets.UTF_8)).use { it.readText() }
        } else {
            ""
        }
        connection.disconnect()

        if (status !in 200..299) {
            throw ApiException("Road routing is temporarily unavailable.")
        }

        val json = try {
            JSONObject(text.ifBlank { "{}" })
        } catch (_: Exception) {
            throw ApiException("Invalid road route response.")
        }

        if (!json.optString("code", "").equals("Ok", ignoreCase = true)) {
            throw ApiException("No driveable route was found.")
        }

        val route = json.optJSONArray("routes")?.optJSONObject(0)
            ?: throw ApiException("Road route data is missing.")
        val coordinatesJson = route.optJSONObject("geometry")?.optJSONArray("coordinates")
            ?: throw ApiException("Road route geometry is missing.")

        val points = buildList {
            for (i in 0 until coordinatesJson.length()) {
                val pair = coordinatesJson.optJSONArray(i) ?: continue
                if (pair.length() < 2) continue
                val longitude = pair.optDouble(0, Double.NaN)
                val latitude = pair.optDouble(1, Double.NaN)
                if (latitude.isFinite() && longitude.isFinite()) {
                    add(GeoPoint(latitude, longitude))
                }
            }
        }

        if (points.size < 2) throw ApiException("Road route geometry is empty.")

        RoadRoute(
            points = points,
            distanceMeters = route.optDouble("distance", 0.0),
            durationSeconds = route.optDouble("duration", 0.0),
            approximate = false
        )
    }

    suspend fun loadOrderTracking(token: String, orderNo: String): OrderTracking = withContext(Dispatchers.IO) {
        val encoded = java.net.URLEncoder.encode(orderNo, Charsets.UTF_8.name())
        val json = request("GET", "orders/tracking.php?order_no=$encoded", token = token)
        val data = json.optJSONObject("data") ?: throw ApiException("Tracking data is missing.")
        val order = data.optJSONObject("order") ?: throw ApiException("Order tracking is unavailable.")

        fun point(obj: JSONObject?, latKey: String = "latitude", lngKey: String = "longitude"): GeoPoint? {
            if (obj == null || obj.isNull(latKey) || obj.isNull(lngKey)) return null
            val lat = obj.optDouble(latKey, Double.NaN)
            val lng = obj.optDouble(lngKey, Double.NaN)
            return if (lat.isFinite() && lng.isFinite()) GeoPoint(lat, lng) else null
        }

        val vendor = data.optJSONObject("vendor")
        val delivery = data.optJSONObject("delivery")
        val riderJson = data.optJSONObject("rider")
        val rider = riderJson?.let { r ->
            RiderTrackingInfo(
                id = r.optLong("id"),
                name = r.optString("name", "AYOO Rider"),
                phone = null,
                onlineStatus = r.optString("online_status", "offline"),
                location = point(r),
                lastLocationAt = r.optString("last_location_at").takeIf { it.isNotBlank() && it != "null" },
                locationFresh = r.optBoolean("location_fresh", false)
            )
        }
        val routeJson = data.optJSONObject("live_route")
        val liveRoute = routeJson?.optString("encoded_polyline")
            ?.takeIf { it.isNotBlank() }
            ?.let { encoded ->
                decodeGooglePolyline(encoded).takeIf { it.size >= 2 }?.let { points ->
                    RoadRoute(
                        points = points,
                        distanceMeters = routeJson.optDouble("distance_meters", 0.0),
                        durationSeconds = routeJson.optDouble("duration_seconds", 0.0),
                        approximate = false
                    )
                }
            }

        OrderTracking(
            orderNo = order.optString("display_order_no", order.optString("order_no", orderNo)),
            status = order.optString("status", "pending"),
            statusLabel = order.optString("status_label", statusLabel(order.optString("status", "pending"))),
            storeName = vendor?.optString("name", "AYOO Store") ?: "AYOO Store",
            storeAddress = vendor?.optString("address", "") ?: "",
            storeLocation = point(vendor),
            deliveryAddress = delivery?.optString("address", "") ?: "",
            deliveryLocation = point(delivery),
            rider = rider,
            liveRoute = liveRoute,
            updatedAt = order.optString("updated_at", ""),
            riderCompletingPreviousDelivery = order.optBoolean("rider_completing_previous_delivery", false),
            estimatedPickupSeconds = if(order.has("estimated_pickup_seconds")&&!order.isNull("estimated_pickup_seconds")) order.optInt("estimated_pickup_seconds") else null,
            dispatchNotice = data.optString("dispatch_notice").takeIf { it.isNotBlank() && it != "null" },
            sharedDeliveryEtaUtc = data.optJSONObject("shared_delivery")?.optString("eta_utc")?.takeIf { it.isNotBlank() && it != "null" }
        )
    }

    private fun decodeGooglePolyline(encoded: String): List<GeoPoint> {
        val points = mutableListOf<GeoPoint>()
        var index = 0
        var latitude = 0
        var longitude = 0
        while (index < encoded.length) {
            var result = 0
            var shift = 0
            var value: Int
            do {
                if (index >= encoded.length) return emptyList()
                value = encoded[index++].code - 63
                result = result or ((value and 0x1f) shl shift)
                shift += 5
            } while (value >= 0x20)
            latitude += if ((result and 1) != 0) (result shr 1).inv() else result shr 1

            result = 0
            shift = 0
            do {
                if (index >= encoded.length) return emptyList()
                value = encoded[index++].code - 63
                result = result or ((value and 0x1f) shl shift)
                shift += 5
            } while (value >= 0x20)
            longitude += if ((result and 1) != 0) (result shr 1).inv() else result shr 1
            points += GeoPoint(latitude / 1e5, longitude / 1e5)
        }
        return points
    }



    suspend fun loadPricingQuote(
        token: String,
        service: String,
        subtotal: Double,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        vendorId: Long? = null,
        pickupLatitude: Double? = null,
        pickupLongitude: Double? = null,
        promoCode: String = ""
    ): PricingQuote = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("service", service)
            .put("subtotal", subtotal)
            .put("delivery_latitude", deliveryLatitude)
            .put("delivery_longitude", deliveryLongitude)
            .put("promo_code", promoCode.trim())
        vendorId?.let { body.put("vendor_id", it) }
        pickupLatitude?.let { body.put("pickup_latitude", it) }
        pickupLongitude?.let { body.put("pickup_longitude", it) }
        val data = request("POST", "pricing/quote.php", body, token).optJSONObject("data")
            ?: throw ApiException("Pricing quote is unavailable.")
        PricingQuote(
            distanceKm = data.optDouble("distance_km", 0.0),
            deliveryFee = data.optDouble("delivery_fee", 0.0),
            purchaseSubtotal = data.optDouble("purchase_subtotal", subtotal),
            discountAmount = data.optDouble("discount_amount", 0.0),
            promoCode = data.optString("promo_code").takeIf { it.isNotBlank() && it != "null" },
            promoName = data.optString("promo_name").takeIf { it.isNotBlank() && it != "null" },
            total = data.optDouble("total", subtotal)
        )
    }


    suspend fun createPabili(
        token: String,
        buyFrom: String,
        itemList: String,
        pickupLatitude: Double,
        pickupLongitude: Double,
        deliveryAddress: String,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        estimatedBudget: Double,
        paymentMethod: String,
        notes: String,
        referenceImageBase64: String?,
        promoCode: String = ""
    ): PabiliRequest = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("buy_from", buyFrom.trim())
            .put("item_list", itemList.trim())
            .put("pickup_latitude", pickupLatitude)
            .put("pickup_longitude", pickupLongitude)
            .put("delivery_address", deliveryAddress.trim())
            .put("delivery_latitude", deliveryLatitude)
            .put("delivery_longitude", deliveryLongitude)
            .put("estimated_budget", estimatedBudget)
            .put("payment_method", paymentMethod)
            .put("notes", notes.trim())
            .put("promo_code", promoCode.trim())
        if (!referenceImageBase64.isNullOrBlank()) body.put("reference_image_base64", referenceImageBase64)
        val json = request("POST", "pabili/create.php", body, token)
        val obj = json.optJSONObject("data")?.optJSONObject("request")
            ?: throw ApiException("Pabili request data is missing.")
        parsePabili(obj)
    }

    suspend fun loadPabiliRequests(token: String): List<PabiliRequest> = withContext(Dispatchers.IO) {
        val json = request("GET", "pabili/index.php", token = token)
        val arr = json.optJSONObject("data")?.optJSONArray("requests") ?: return@withContext emptyList()
        buildList { for (i in 0 until arr.length()) arr.optJSONObject(i)?.let { add(parsePabili(it)) } }
    }

    suspend fun loadPabiliTracking(token: String, id: Long): PabiliRequest = withContext(Dispatchers.IO) {
        val json = request("GET", "pabili/tracking.php?id=$id", token = token)
        val obj = json.optJSONObject("data")?.optJSONObject("request")
            ?: throw ApiException("Pabili tracking data is missing.")
        parsePabili(obj)
    }

    suspend fun cancelPabili(token: String, id: Long) = withContext(Dispatchers.IO) {
        request("POST", "pabili/cancel.php", JSONObject().put("id", id), token)
        Unit
    }

    suspend fun loadSocialFeed(token: String?, following: Boolean = false, offset: Int = 0): List<SocialPost> = withContext(Dispatchers.IO) {
        val mode = if (following) "following" else "for_you"
        val arr = request("GET", "social/feed.php?mode=$mode&limit=20&offset=$offset", token = token)
            .optJSONObject("data")?.optJSONArray("posts") ?: return@withContext emptyList()
        buildList { for (i in 0 until arr.length()) arr.optJSONObject(i)?.let { add(parseSocialPost(it)) } }
    }

    suspend fun loadVendorSocialPosts(token: String?, vendorId: Long): List<SocialPost> = withContext(Dispatchers.IO) {
        val arr = request("GET", "social/feed.php?mode=for_you&vendor_id=$vendorId&limit=60&offset=0", token = token)
            .optJSONObject("data")?.optJSONArray("posts") ?: return@withContext emptyList()
        buildList { for (i in 0 until arr.length()) arr.optJSONObject(i)?.let { add(parseSocialPost(it)) } }
    }

    suspend fun loadSocialMedia(token: String?, postId: Long): SocialMedia = withContext(Dispatchers.IO) {
        val connection = (URL(AppEnvironment.apiBaseUrl + "social/media.php?id=$postId").openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"; connectTimeout = 10_000; readTimeout = 30_000; doInput = true; useCaches = false; setRequestProperty("Cache-Control", "no-cache")
            if (!token.isNullOrBlank()) setRequestProperty("Authorization", "Bearer $token")
        }
        val status = connection.responseCode
        if (status !in 200..299) { connection.disconnect(); throw ApiException("Unable to load social media.") }
        val mime = connection.contentType?.substringBefore(';') ?: "application/octet-stream"
        val bytes = connection.inputStream.use { it.readBytes() }
        connection.disconnect()
        SocialMedia(bytes, mime)
    }

    suspend fun toggleSocialLike(token: String, postId: Long): SocialLikeResult = withContext(Dispatchers.IO) {
        val data = request("POST", "social/like.php", JSONObject().put("post_id", postId), token).optJSONObject("data") ?: JSONObject()
        SocialLikeResult(data.optBoolean("liked"), data.optInt("likes"))
    }

    suspend fun toggleSocialFollow(token: String, vendorId: Long): Boolean = withContext(Dispatchers.IO) {
        request("POST", "social/follow.php", JSONObject().put("vendor_id", vendorId), token).optJSONObject("data")?.optBoolean("following") ?: false
    }

    suspend fun loadSocialComments(postId: Long): List<SocialComment> = withContext(Dispatchers.IO) {
        val arr = request("GET", "social/comments.php?post_id=$postId").optJSONObject("data")?.optJSONArray("comments") ?: return@withContext emptyList()
        buildList { for (i in 0 until arr.length()) { val c=arr.optJSONObject(i) ?: continue; add(SocialComment(c.optLong("id"), c.optString("name","Customer"), c.optString("comment"), c.optString("created_at"), c.optString("profile_photo").takeIf { it.isNotBlank() && it != "null" })) } }
    }

    suspend fun addSocialComment(token: String, postId: Long, comment: String) = withContext(Dispatchers.IO) { request("POST", "social/comment.php", JSONObject().put("post_id", postId).put("comment", comment), token); Unit }
    suspend fun recordSocialShare(postId: Long) = withContext(Dispatchers.IO) { request("POST", "social/share.php", JSONObject().put("post_id", postId)); Unit }
    suspend fun recordSocialView(postId: Long) = withContext(Dispatchers.IO) { request("POST", "social/view.php", JSONObject().put("post_id", postId)); Unit }
    suspend fun reportSocialPost(token: String, postId: Long, reason: String) = withContext(Dispatchers.IO) { request("POST", "social/report.php", JSONObject().put("target_type","post").put("post_id",postId).put("reason",reason), token); Unit }
    suspend fun reportSocialComment(token: String, commentId: Long, reason: String) = withContext(Dispatchers.IO) { request("POST", "social/report.php", JSONObject().put("target_type","comment").put("comment_id",commentId).put("reason",reason), token); Unit }

    private fun parseSocialPost(p: JSONObject) = SocialPost(
        id=p.optLong("id"), vendorId=p.optLong("vendor_id"), vendorName=p.optString("vendor_name","AYOO Store"), vendorEmoji=p.optString("vendor_emoji","🛍️"),
        vendorProfilePhoto=p.optString("vendor_profile_photo").takeIf{it.isNotBlank()&&it!="null"},
        productId=if(p.has("product_id")&&!p.isNull("product_id")) p.optLong("product_id") else null, productName=p.optString("product_name").takeIf{it.isNotBlank()&&it!="null"},
        mediaType=p.optString("media_type","image"), mediaMime=p.optString("media_mime","image/jpeg"), caption=p.optString("caption"),
        likes=p.optInt("likes"), comments=p.optInt("comments"), shares=p.optInt("shares"), views=p.optInt("views"), liked=p.optBoolean("liked"), following=p.optBoolean("following"), createdAt=p.optString("created_at")
    )

    suspend fun createPharmacyRequest(
        token: String,
        vendorId: Long,
        requestedItems: String,
        prescriptionImageBase64: String,
        deliveryAddress: String,
        deliveryLatitude: Double,
        deliveryLongitude: Double,
        paymentMethod: String,
        notes: String,
        promoCode: String = ""
    ): PharmacyRequest = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("vendor_id", vendorId)
            .put("requested_items", requestedItems.trim())
            .put("prescription_image_base64", prescriptionImageBase64)
            .put("delivery_address", deliveryAddress.trim())
            .put("delivery_latitude", deliveryLatitude)
            .put("delivery_longitude", deliveryLongitude)
            .put("payment_method", paymentMethod)
            .put("notes", notes.trim())
            .put("promo_code", promoCode.trim())
        val obj = request("POST", "pharmacy/create.php", body, token)
            .optJSONObject("data")?.optJSONObject("request")
            ?: throw ApiException("Prescription request data is missing.")
        parsePharmacy(obj)
    }

    suspend fun loadPharmacyRequests(token: String): List<PharmacyRequest> = withContext(Dispatchers.IO) {
        val arr = request("GET", "pharmacy/index.php", token = token)
            .optJSONObject("data")?.optJSONArray("requests") ?: return@withContext emptyList()
        buildList { for (i in 0 until arr.length()) arr.optJSONObject(i)?.let { add(parsePharmacy(it)) } }
    }

    suspend fun loadPharmacyTracking(token: String, id: Long): PharmacyRequest = withContext(Dispatchers.IO) {
        val obj = request("GET", "pharmacy/tracking.php?id=$id", token = token)
            .optJSONObject("data")?.optJSONObject("request")
            ?: throw ApiException("Prescription tracking data is missing.")
        parsePharmacy(obj)
    }

    suspend fun acceptPharmacyQuote(token: String, id: Long) = withContext(Dispatchers.IO) {
        request("POST", "pharmacy/accept_quote.php", JSONObject().put("id", id), token); Unit
    }

    suspend fun respondPharmacyClarification(token: String, id: Long, message: String) = withContext(Dispatchers.IO) {
        request("POST", "pharmacy/respond.php", JSONObject().put("id", id).put("message", message), token); Unit
    }

    suspend fun cancelPharmacyRequest(token: String, id: Long) = withContext(Dispatchers.IO) {
        request("POST", "pharmacy/cancel.php", JSONObject().put("id", id), token); Unit
    }

    private fun parsePharmacy(obj: JSONObject): PharmacyRequest {
        fun point(latKey: String, lngKey: String): GeoPoint? {
            if (!obj.has(latKey) || obj.isNull(latKey) || !obj.has(lngKey) || obj.isNull(lngKey)) return null
            val lat = obj.optDouble(latKey, Double.NaN)
            val lng = obj.optDouble(lngKey, Double.NaN)
            return if (lat.isFinite() && lng.isFinite()) GeoPoint(lat, lng) else null
        }
        val delivery = point("delivery_latitude", "delivery_longitude") ?: GeoPoint(0.0, 0.0)
        return PharmacyRequest(
            id = obj.optLong("id"),
            requestNo = obj.optString("request_no"),
            status = obj.optString("status", "submitted"),
            statusLabel = obj.optString("status_label", "Waiting for pharmacy"),
            paymentMethod = obj.optString("payment_method", "cod"),
            paymentStatus = obj.optString("payment_status", "unpaid"),
            requestedItems = obj.optString("requested_items"),
            prescriptionImageUrl = obj.optString("prescription_image_url"),
            customerNotes = obj.optString("customer_notes").takeIf { it.isNotBlank() && it != "null" },
            pharmacyMessage = obj.optString("pharmacy_message").takeIf { it.isNotBlank() && it != "null" },
            customerResponse = obj.optString("customer_response").takeIf { it.isNotBlank() && it != "null" },
            availabilityNotes = obj.optString("availability_notes").takeIf { it.isNotBlank() && it != "null" },
            quotedSubtotal = if (obj.has("quoted_subtotal") && !obj.isNull("quoted_subtotal")) obj.optDouble("quoted_subtotal") else null,
            deliveryFee = obj.optDouble("delivery_fee", 30.0),
            total = obj.optDouble("total", 30.0),
            deliveryAddress = obj.optString("delivery_address"),
            delivery = delivery,
            pharmacyId = obj.optLong("pharmacy_id"),
            pharmacyName = obj.optString("pharmacy_name", "Pharmacy"),
            pharmacyAddress = obj.optString("pharmacy_address"),
            pharmacyLocation = point("pharmacy_latitude", "pharmacy_longitude"),
            riderId = if (obj.has("rider_id") && !obj.isNull("rider_id")) obj.optLong("rider_id") else null,
            riderName = obj.optString("rider_name").takeIf { it.isNotBlank() && it != "null" },
            riderPhone = null,
            riderLocation = point("rider_latitude", "rider_longitude"),
            riderLocationFresh = obj.optBoolean("rider_location_fresh", false),
            createdAt = obj.optString("created_at"),
            updatedAt = obj.optString("updated_at")
        )
    }

    private fun parsePabili(obj: JSONObject): PabiliRequest {
        fun point(latKey: String, lngKey: String): GeoPoint? {
            if (!obj.has(latKey) || obj.isNull(latKey) || !obj.has(lngKey) || obj.isNull(lngKey)) return null
            val lat = obj.optDouble(latKey, Double.NaN)
            val lng = obj.optDouble(lngKey, Double.NaN)
            return if (lat.isFinite() && lng.isFinite()) GeoPoint(lat, lng) else null
        }
        val pickup = point("pickup_latitude", "pickup_longitude") ?: GeoPoint(0.0, 0.0)
        val delivery = point("delivery_latitude", "delivery_longitude") ?: GeoPoint(0.0, 0.0)
        return PabiliRequest(
            id = obj.optLong("id"),
            requestNo = obj.optString("request_no"),
            status = obj.optString("status", "pending"),
            statusLabel = obj.optString("status_label", "Finding a rider"),
            paymentMethod = obj.optString("payment_method", "cod"),
            paymentStatus = obj.optString("payment_status", "unpaid"),
            buyFrom = obj.optString("buy_from"),
            itemList = obj.optString("item_list"),
            pickup = pickup,
            deliveryAddress = obj.optString("delivery_address"),
            delivery = delivery,
            estimatedBudget = obj.optDouble("estimated_budget"),
            actualPurchaseAmount = if (obj.has("actual_purchase_amount") && !obj.isNull("actual_purchase_amount")) obj.optDouble("actual_purchase_amount") else null,
            deliveryFee = obj.optDouble("delivery_fee"),
            total = obj.optDouble("total"),
            notes = obj.optString("notes").takeIf { it.isNotBlank() && it != "null" },
            referenceImageUrl = obj.optString("reference_image_url").takeIf { it.isNotBlank() && it != "null" },
            receiptImageUrl = obj.optString("receipt_image_url").takeIf { it.isNotBlank() && it != "null" },
            riderId = if (obj.has("rider_id") && !obj.isNull("rider_id")) obj.optLong("rider_id") else null,
            riderName = obj.optString("rider_name").takeIf { it.isNotBlank() && it != "null" },
            riderPhone = null,
            riderLocation = point("rider_latitude", "rider_longitude"),
            riderLocationFresh = obj.optBoolean("rider_location_fresh", false),
            createdAt = obj.optString("created_at"),
            updatedAt = obj.optString("updated_at")
        )
    }

    private fun parseOrder(order: JSONObject): OrderSummary {
        val rawStatus = order.optString("status", "pending")
        return OrderSummary(
            id = order.optString("order_no", order.optString("id")),
            displayOrderNo = order.optString("display_order_no", order.optString("order_no", order.optString("id"))),
            storeName = order.optString("store_name", "AYOO Store"),
            status = order.optString("status_label", statusLabel(rawStatus)),
            rawStatus = rawStatus,
            total = order.optDouble("total", 0.0),
            eta = order.optString("eta", if (rawStatus == "delivered") "Completed" else "20-30 mins"),
            paymentMethod = order.optString("payment_method", "cod"),
            paymentStatus = order.optString("payment_status", "unpaid"),
            deliveryAddress = order.optString("delivery_address", ""),
            createdAt = order.optString("created_at", ""),
            cancellationReason = order.optString("cancellation_reason").takeIf { it.isNotBlank() && it != "null" },
            riderId = if (order.has("rider_id") && !order.isNull("rider_id")) order.optLong("rider_id") else null,
            trackingAvailable = order.optBoolean(
                "tracking_available",
                rawStatus in setOf("rider_assigned", "picked_up", "on_the_way") && order.has("rider_id") && !order.isNull("rider_id")
            ),
            dispatchState = order.optString("dispatch_state").takeIf { it.isNotBlank() && it != "null" },
            riderCompletingPreviousDelivery = order.optBoolean("rider_completing_previous_delivery", false),
            estimatedPickupSeconds = if(order.has("estimated_pickup_seconds")&&!order.isNull("estimated_pickup_seconds")) order.optInt("estimated_pickup_seconds") else null
        )
    }

    private fun statusLabel(status: String): String = when (status.lowercase()) {
        "pending" -> "Pending"
        "accepted" -> "Accepted"
        "preparing" -> "Preparing"
        "ready_for_pickup" -> "Ready for pickup"
        "rider_assigned" -> "Rider assigned"
        "picked_up" -> "Picked up"
        "on_the_way" -> "On the way"
        "delivered" -> "Delivered"
        "cancelled" -> "Cancelled"
        else -> status.replace('_', ' ').replaceFirstChar { if (it.isLowerCase()) it.titlecase() else it.toString() }
    }

    private fun parseAuth(json: JSONObject): AuthResult {
        val data = json.optJSONObject("data") ?: throw ApiException("Invalid server response.")
        val user = data.optJSONObject("user") ?: throw ApiException("User data is missing.")
        return AuthResult(
            token = data.optString("token"),
            user = CustomerUser(
                id = user.optLong("id"),
                name = user.optString("name"),
                email = user.optString("email").takeIf { it.isNotBlank() && it != "null" },
                phone = user.optString("phone").takeIf { it.isNotBlank() && it != "null" },
                profilePhoto = user.optString("profile_photo").takeIf { it.isNotBlank() && it != "null" }
            )
        )
    }

    suspend fun walletRequest(token:String,path:String="index.php",body:JSONObject?=null):JSONObject = withContext(Dispatchers.IO) {
        require(path.substringBefore('?') in listOf("index.php","methods.php","topup.php","status.php"))
        request(if(body==null) "GET" else "POST","wallet/"+path,body,token).getJSONObject("data")
    }

    suspend fun shopping(token: String, orderNo: String = "", orderId: Long = 0, body: JSONObject? = null): JSONObject? = withContext(Dispatchers.IO) {
        val path = "orders/shopping.php?order_no=" + java.net.URLEncoder.encode(orderNo,"UTF-8") + "&order_id=" + orderId
        if (body != null) { body.put("order_no", orderNo).put("order_id", orderId) }
        request(if(body == null) "GET" else "POST", path, body, token).optJSONObject("data")?.optJSONObject("shopping")
    }

    private fun request(method: String, path: String, body: JSONObject? = null, token: String? = null): JSONObject {
        if (path in listOf("orders/create.php", "pabili/create.php", "pharmacy/create.php")) customerGps?.let {
            body?.put("customer_latitude",it.latitude)?.put("customer_longitude",it.longitude)?.put("customer_location_at",it.recordedAt)
        }

        val url = URL(AppEnvironment.apiBaseUrl + path)
        val connection = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 10_000
            readTimeout = 15_000
            setRequestProperty("Accept", "application/json")
            setRequestProperty("Content-Type", "application/json; charset=utf-8")
            if (method == "GET") { useCaches = false; setRequestProperty("Cache-Control", "no-cache, no-store"); setRequestProperty("Pragma", "no-cache") }
            if (!token.isNullOrBlank()) setRequestProperty("Authorization", "Bearer $token")
            doInput = true
        }
        if (method != "GET" && body != null) {
            connection.doOutput = true
            connection.outputStream.bufferedWriter(Charsets.UTF_8).use { it.write(body.toString()) }
        }

        val status = connection.responseCode
        val stream = if (status in 200..299) connection.inputStream else connection.errorStream
        val text = if (stream != null) BufferedReader(InputStreamReader(stream, Charsets.UTF_8)).use { it.readText() } else ""
        connection.disconnect()
        val json = try { JSONObject(text.ifBlank { "{}" }) } catch (_: Exception) { JSONObject() }
        if (status !in 200..299 || !json.optBoolean("success", status in 200..299)) {
            throw ApiException(json.optString("message", "Server error ($status)."), json.optString("code"), json.optString("title"), json.optBoolean("retryable"))
        }
        return json
    }
}
