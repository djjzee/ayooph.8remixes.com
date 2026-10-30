package com.jcdevstudio.ayoovendorapp.core.network

import com.jcdevstudio.ayoovendorapp.core.config.AppEnvironment
import com.jcdevstudio.ayoovendorapp.model.VendorAccount
import com.jcdevstudio.ayoovendorapp.model.VendorAssignedRider
import com.jcdevstudio.ayoovendorapp.model.VendorCustomer
import com.jcdevstudio.ayoovendorapp.model.VendorDashboard
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceStore
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceHome
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceDeal
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceCategory
import com.jcdevstudio.ayoovendorapp.model.VendorEarningOrder
import com.jcdevstudio.ayoovendorapp.model.VendorEarnings
import com.jcdevstudio.ayoovendorapp.model.VendorOrder
import com.jcdevstudio.ayoovendorapp.model.VendorPayout
import com.jcdevstudio.ayoovendorapp.model.VendorOrderItem
import com.jcdevstudio.ayoovendorapp.model.VendorPharmacyRequest
import com.jcdevstudio.ayoovendorapp.model.VendorProduct
import com.jcdevstudio.ayoovendorapp.model.VendorProductCategory
import com.jcdevstudio.ayoovendorapp.model.VendorStats
import com.jcdevstudio.ayoovendorapp.model.VendorStoreProfile
import com.jcdevstudio.ayoovendorapp.model.VendorSocialPost
import com.jcdevstudio.ayoovendorapp.model.VendorFeedPost
import com.jcdevstudio.ayoovendorapp.model.VendorSocialComment
import com.jcdevstudio.ayoovendorapp.model.VendorSocialMedia
import com.jcdevstudio.ayoovendorapp.model.VendorSocialLikeResult
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.BufferedReader
import java.io.DataOutputStream
import java.io.InputStreamReader
import java.net.HttpURLConnection
import java.net.URL

class VendorApiException(message: String) : Exception(message)

data class VendorAuthResult(val token: String, val vendor: VendorAccount)
data class VendorStaffAccount(val userId: Long, val name: String, val email: String, val phone: String, val role: String, val mustChangePassword: Boolean)

data class VendorServiceAreaCheck(
    val available: Boolean,
    val cityName: String?,
    val provinceName: String?,
    val message: String
)

object VendorApiClient {
    suspend fun loadActiveServiceCities(): List<String> = withContext(Dispatchers.IO) {
        val json = request("GET", "service-areas.php?role=vendor&fresh=${System.currentTimeMillis()}")
        val data = json.optJSONObject("data") ?: JSONObject()
        val cities = data.optJSONArray("cities")
        buildList {
            if (cities != null) {
                for (i in 0 until cities.length()) {
                    val city = cities.optJSONObject(i) ?: continue
                    val name = city.optString("city_name").trim()
                    val province = city.optString("province_name").trim()
                    if (name.isNotBlank()) add(if (province.isNotBlank()) "$name, $province" else name)
                }
            }
        }
    }

    suspend fun checkServiceArea(latitude: Double, longitude: Double): VendorServiceAreaCheck = withContext(Dispatchers.IO) {
        val json = request(
            "GET",
            "service-areas.php?role=vendor&lat=$latitude&lng=$longitude&fresh=${System.currentTimeMillis()}"
        )
        val data = json.optJSONObject("data") ?: JSONObject()
        val city = data.optJSONObject("city")
        VendorServiceAreaCheck(
            available = data.optBoolean("available", false),
            cityName = city?.optString("city_name")?.takeIf { it.isNotBlank() && it != "null" },
            provinceName = city?.optString("province_name")?.takeIf { it.isNotBlank() && it != "null" },
            message = data.optString("message", "AYOO is not available at this location yet.")
        )
    }

    suspend fun register(
        name: String,
        email: String,
        phone: String,
        password: String,
        businessName: String,
        businessType: String,
        address: String,
        latitude: Double,
        longitude: Double
    ): String = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("name", name).put("email", email).put("phone", phone).put("password", password)
            .put("business_name", businessName).put("business_type", businessType).put("address", address)
            .put("latitude", latitude).put("longitude", longitude)
        request("POST", "vendor/auth/register.php", body).optString("message", "Vendor application submitted.")
    }

    suspend fun login(identifier: String, password: String): VendorAuthResult = withContext(Dispatchers.IO) {
        val json = request("POST", "vendor/auth/login.php", JSONObject().put("identifier", identifier).put("password", password))
        val data = json.optJSONObject("data") ?: throw VendorApiException("Invalid server response.")
        val vendor = data.optJSONObject("vendor") ?: throw VendorApiException("Vendor data is missing.")
        VendorAuthResult(
            token = data.optString("token"),
            vendor = VendorAccount(
                userId = vendor.optLong("user_id"), vendorId = vendor.optLong("vendor_id"), name = vendor.optString("name"),
                email = vendor.optString("email").takeIf { it.isNotBlank() && it != "null" },
                phone = vendor.optString("phone").takeIf { it.isNotBlank() && it != "null" },
                businessName = vendor.optString("business_name"), businessType = vendor.optString("business_type", "food"),
                address = vendor.optString("address"), isOpen = vendor.optBoolean("is_open", true),
                accountRole = vendor.optString("account_role", "ceo"), mustChangePassword = vendor.optBoolean("must_change_password", false)
            )
        )
    }

    suspend fun loginWithGoogle(idToken: String): VendorAuthResult = withContext(Dispatchers.IO) {
        val json = request("POST", "auth/google/android.php", JSONObject().put("id_token", idToken).put("role", "vendor"))
        val data = json.optJSONObject("data") ?: throw VendorApiException("Invalid Google sign-in response.")
        val vendor = data.optJSONObject("vendor") ?: throw VendorApiException("Vendor account is missing.")
        VendorAuthResult(
            token = data.optString("token"),
            vendor = VendorAccount(
                userId = vendor.optLong("user_id"), vendorId = vendor.optLong("vendor_id"), name = vendor.optString("name"),
                email = vendor.optString("email").takeIf { it.isNotBlank() && it != "null" },
                phone = vendor.optString("phone").takeIf { it.isNotBlank() && it != "null" },
                businessName = vendor.optString("business_name"), businessType = vendor.optString("business_type", "food"),
                address = vendor.optString("address"), isOpen = vendor.optBoolean("is_open", true),
                accountRole = vendor.optString("account_role", "ceo"), mustChangePassword = vendor.optBoolean("must_change_password", false)
            )
        )
    }

    suspend fun accountAction(token: String, action: String, fields: JSONObject = JSONObject()): JSONObject = withContext(Dispatchers.IO) {
        fields.put("action", action)
        request("POST", "vendor/accounts.php", fields, token).optJSONObject("data") ?: JSONObject()
    }

    suspend fun listStaff(token: String): List<VendorStaffAccount> = withContext(Dispatchers.IO) {
        val rows = accountAction(token, "list").optJSONArray("accounts")
        buildList {
            if (rows != null) for (i in 0 until rows.length()) {
                val row = rows.optJSONObject(i) ?: continue
                add(VendorStaffAccount(row.optLong("id"), row.optString("name"), row.optString("email"), row.optString("phone"), row.optString("staff_role"), row.optBoolean("must_change_password")))
            }
        }
    }

    suspend fun logout(token: String) = withContext(Dispatchers.IO) {
        request("POST", "auth/logout.php", JSONObject(), token)
        Unit
    }


    suspend fun loadMarketplaceHome(): VendorMarketplaceHome = withContext(Dispatchers.IO) {
        val data = request("GET", "home.php?fresh=${System.currentTimeMillis()}")
            .optJSONObject("data") ?: JSONObject()

        val storeArray = data.optJSONArray("stores")
        val stores = buildList {
            if (storeArray != null) {
                for (i in 0 until storeArray.length()) {
                    val s = storeArray.optJSONObject(i) ?: continue
                    add(
                        VendorMarketplaceStore(
                            id = s.optLong("id"),
                            name = s.optString("name", "AYOO Store"),
                            type = s.optString("type", "food").lowercase(),
                            subtitle = s.optString("subtitle"),
                            deliveryMinutes = s.optString("delivery_minutes", "20-30 mins"),
                            rating = s.optDouble("rating", 4.8),
                            emoji = s.optString("emoji", "🛍️"),
                            address = s.optString("address"),
                            isOpen = s.optBoolean("is_open", true),
                            imageUrl = nullableString(s, "image_url")
                        )
                    )
                }
            }
        }

        val categoryArray = data.optJSONArray("shop_categories")
        val categories = buildList {
            if (categoryArray != null) {
                for (i in 0 until categoryArray.length()) {
                    val c = categoryArray.optJSONObject(i) ?: continue
                    add(
                        VendorMarketplaceCategory(
                            key = c.optString("key"),
                            label = c.optString("label"),
                            fallback = c.optString("fallback", "🛍️"),
                            iconUrl = nullableString(c, "icon_url")
                        )
                    )
                }
            }
        }

        val dealArray = data.optJSONArray("limited_deals")
        val deals = buildList {
            if (dealArray != null) {
                for (i in 0 until dealArray.length()) {
                    val d = dealArray.optJSONObject(i) ?: continue
                    add(
                        VendorMarketplaceDeal(
                            productId = d.optLong("product_id"),
                            vendorId = d.optLong("vendor_id"),
                            productName = d.optString("product_name"),
                            vendorName = d.optString("vendor_name"),
                            regularPrice = d.optDouble("regular_price"),
                            promoPrice = d.optDouble("promo_price"),
                            imageUrl = nullableString(d, "image_url")
                        )
                    )
                }
            }
        }

        VendorMarketplaceHome(
            stores = stores,
            categories = categories,
            bannerImageUrl = nullableString(data, "banner_image_url"),
            limitedDeals = deals
        )
    }

    suspend fun loadDashboard(token: String): VendorDashboard = withContext(Dispatchers.IO) {
        val data = request("GET", "vendor/dashboard.php", token = token).optJSONObject("data")
            ?: throw VendorApiException("Dashboard data is missing.")
        val vendor = data.optJSONObject("vendor") ?: JSONObject()
        val stats = data.optJSONObject("stats") ?: JSONObject()
        VendorDashboard(
            businessName = vendor.optString("business_name", "AYOO Store"),
            businessType = vendor.optString("business_type", "food"),
            address = vendor.optString("address"),
            latitude = nullableDouble(vendor, "latitude"), longitude = nullableDouble(vendor, "longitude"),
            profilePhoto = nullableString(vendor, "profile_photo"),
            logoUrl = nullableString(vendor, "logo_url"),
            isOpen = vendor.optBoolean("is_open", true), subtitle = vendor.optString("subtitle"),
            deliveryMinutes = vendor.optString("delivery_minutes", "20-30 mins"),
            openingTime = nullableString(vendor, "opening_time"), closingTime = nullableString(vendor, "closing_time"),
            minimumOrder = vendor.optDouble("minimum_order", 0.0), preparationMinutes = vendor.optInt("preparation_minutes", 20),
            rating = vendor.optDouble("rating", 4.8), emoji = vendor.optString("emoji", "🛍️"),
            stats = VendorStats(
                totalOrders = stats.optInt("total_orders"), pendingOrders = stats.optInt("pending_orders"),
                activeOrders = stats.optInt("active_orders"), deliveredSales = stats.optDouble("delivered_sales"),
                todayOrders = stats.optInt("today_orders"), todaySales = stats.optDouble("today_sales"),
                totalProducts = stats.optInt("total_products"), availableProducts = stats.optInt("available_products"),
                soldOutProducts = stats.optInt("sold_out_products")
            )
        )
    }

    suspend fun loadOrders(token: String): List<VendorOrder> = withContext(Dispatchers.IO) {
        val arr = request("GET", "vendor/orders/index.php", token = token).optJSONObject("data")?.optJSONArray("orders")
            ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val order = arr.optJSONObject(i) ?: continue
                val customerJson = order.optJSONObject("customer") ?: JSONObject()
                val riderJson = order.optJSONObject("assigned_rider")
                val itemsJson = order.optJSONArray("items")
                val items = buildList {
                    if (itemsJson != null) for (j in 0 until itemsJson.length()) {
                        val item = itemsJson.optJSONObject(j) ?: continue
                        add(VendorOrderItem(
                            productId = if (item.isNull("product_id")) null else item.optLong("product_id"),
                            name = item.optString("name"), unitPrice = item.optDouble("unit_price"),
                            quantity = item.optInt("quantity"), lineTotal = item.optDouble("line_total"),
                            imageUrl = nullableString(item, "image_url")
                        ))
                    }
                }
                add(VendorOrder(
                    id = order.optLong("id"), orderNo = order.optString("order_no"), status = order.optString("status", "pending"),
                    statusLabel = order.optString("status_label", "Pending"), paymentMethod = order.optString("payment_method", "cod"),
                    paymentStatus = order.optString("payment_status", "unpaid"), subtotal = order.optDouble("subtotal"),
                    deliveryFee = order.optDouble("delivery_fee"), total = order.optDouble("total"),
                    deliveryAddress = order.optString("delivery_address"), notes = nullableString(order, "notes"),
                    createdAt = order.optString("created_at"),
                    customer = VendorCustomer(customerJson.optString("name", "Customer"), nullableString(customerJson, "phone"), nullableString(customerJson, "email")),
                    items = items, fulfillmentMethod = order.optString("fulfillment_method","delivery"),
                    scheduledLabel = nullableString(order,"scheduled_label"), canPrepare = order.optBoolean("can_prepare",true),
                    assignedRider = riderJson?.let {
                        VendorAssignedRider(
                            id = it.optLong("id"), name = it.optString("name", "AYOO Rider"),
                            photoUrl = nullableString(it, "photo_url"), vehiclePlate = nullableString(it, "vehicle_plate")
                        )
                    },
                    totalItems = order.optInt("total_items", items.sumOf { it.quantity })
                ))
            }
        }
    }

    suspend fun updateOrderStatus(token: String, orderId: Long, status: String, reason: String? = null) = withContext(Dispatchers.IO) {
        val body = JSONObject().put("order_id", orderId).put("status", status)
        if (!reason.isNullOrBlank()) body.put("reason", reason)
        request("POST", "vendor/orders/status.php", body, token)
        Unit
    }

    suspend fun confirmOrderHandover(token: String, orderId: Long, expectedRiderId: Long, bagCount: Int) = withContext(Dispatchers.IO) {
        request(
            "POST", "vendor/orders/handover.php",
            JSONObject().put("order_id", orderId).put("expected_rider_id", expectedRiderId).put("bag_count", bagCount),
            token
        )
        Unit
    }

    suspend fun loadProducts(token: String): List<VendorProduct> = withContext(Dispatchers.IO) {
        val arr = request("GET", "vendor/products/index.php", token = token).optJSONObject("data")?.optJSONArray("products")
            ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val p = arr.optJSONObject(i) ?: continue
                add(parseProduct(p))
            }
        }
    }

    suspend fun loadProductCategories(token: String): List<VendorProductCategory> = withContext(Dispatchers.IO) {
        val arr = request("GET", "vendor/categories/index.php", token = token)
            .optJSONObject("data")?.optJSONArray("categories") ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val c = arr.optJSONObject(i) ?: continue
                add(VendorProductCategory(c.optLong("id"), c.optString("name"), c.optInt("product_count")))
            }
        }
    }

    suspend fun addProductCategory(token: String, name: String): VendorProductCategory = withContext(Dispatchers.IO) {
        val c = request("POST", "vendor/categories/save.php", JSONObject().put("name", name), token)
            .optJSONObject("data")?.optJSONObject("category")
            ?: throw VendorApiException("Saved category data is missing.")
        VendorProductCategory(c.optLong("id"), c.optString("name"), c.optInt("product_count"))
    }

    suspend fun deleteProductCategory(token: String, categoryId: Long) = withContext(Dispatchers.IO) {
        request("POST", "vendor/categories/delete.php", JSONObject().put("category_id", categoryId), token)
        Unit
    }

    suspend fun saveProduct(token: String, product: VendorProduct): VendorProduct = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("id", product.id).put("name", product.name).put("description", product.description)
            .put("category", product.category).put("price", product.price)
            .put("promo_price", product.promoPrice ?: JSONObject.NULL)
            .put("stock_quantity", product.stockQuantity ?: JSONObject.NULL)
            .put("is_available", product.isAvailable)
            .put("is_limited_deal", product.isLimitedDeal)
            .put("is_popular", product.isPopular)
        val obj = request("POST", "vendor/products/save.php", body, token).optJSONObject("data")?.optJSONObject("product")
            ?: throw VendorApiException("Saved product data is missing.")
        parseProduct(obj)
    }

    suspend fun deleteProduct(token: String, productId: Long) = withContext(Dispatchers.IO) {
        request("POST", "vendor/products/delete.php", JSONObject().put("product_id", productId), token)
        Unit
    }

    suspend fun setProductAvailability(token: String, productId: Long, isAvailable: Boolean) = withContext(Dispatchers.IO) {
        request("POST", "vendor/products/toggle.php", JSONObject().put("product_id", productId).put("is_available", isAvailable), token)
        Unit
    }

    suspend fun uploadProductImage(token: String, productId: Long, bytes: ByteArray, mimeType: String): String = withContext(Dispatchers.IO) {
        val boundary = "AYOO-${System.currentTimeMillis()}"
        val url = URL(AppEnvironment.apiBaseUrl + "vendor/products/image.php")
        val connection = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "POST"
            connectTimeout = 15_000
            readTimeout = 30_000
            setRequestProperty("Accept", "application/json")
            setRequestProperty("Content-Type", "multipart/form-data; boundary=$boundary")
            setRequestProperty("Authorization", "Bearer $token")
            doInput = true
            doOutput = true
        }
        DataOutputStream(connection.outputStream).use { out ->
            fun writeText(value: String) = out.write(value.toByteArray(Charsets.UTF_8))
            writeText("--$boundary\r\nContent-Disposition: form-data; name=\"product_id\"\r\n\r\n$productId\r\n")
            val ext = when (mimeType) { "image/png" -> "png"; "image/webp" -> "webp"; else -> "jpg" }
            writeText("--$boundary\r\nContent-Disposition: form-data; name=\"image\"; filename=\"product.$ext\"\r\nContent-Type: $mimeType\r\n\r\n")
            out.write(bytes)
            writeText("\r\n--$boundary--\r\n")
        }
        val json = readResponse(connection)
        json.optJSONObject("data")?.optString("image_url").orEmpty()
    }

    suspend fun setStoreOpen(token: String, isOpen: Boolean) = withContext(Dispatchers.IO) {
        request("POST", "vendor/store/toggle.php", JSONObject().put("is_open", isOpen), token)
        Unit
    }

    suspend fun setStoreLocation(token: String, address: String, latitude: Double, longitude: Double) = withContext(Dispatchers.IO) {
        request(
            "POST",
            "vendor/store/location.php",
            JSONObject().put("address", address).put("latitude", latitude).put("longitude", longitude),
            token
        )
        Unit
    }

    suspend fun loadStoreProfile(token: String): VendorStoreProfile = withContext(Dispatchers.IO) {
        val p = request("GET", "vendor/store/profile.php", token = token).optJSONObject("data")?.optJSONObject("profile")
            ?: throw VendorApiException("Store profile is missing.")
        VendorStoreProfile(
            businessName = p.optString("business_name"), businessType = p.optString("business_type", "food"),
            address = p.optString("address"), subtitle = p.optString("subtitle"),
            openingTime = nullableString(p, "opening_time"), closingTime = nullableString(p, "closing_time"),
            minimumOrder = p.optDouble("minimum_order", 0.0), preparationMinutes = p.optInt("preparation_minutes", 20),
            latitude = nullableDouble(p, "latitude"), longitude = nullableDouble(p, "longitude"), isOpen = p.optBoolean("is_open", true),
            profilePhoto = nullableString(p, "profile_photo"),
            logoUrl = nullableString(p, "logo_url"), bannerUrl = nullableString(p, "banner_url"), posterUrl = nullableString(p, "poster_url")
        )
    }

    suspend fun uploadStoreBranding(token: String,kind: String,bytes: ByteArray): String = withContext(Dispatchers.IO) {
        val data=request("POST","vendor/store/branding.php",JSONObject().put("kind",kind).put("image_base64",android.util.Base64.encodeToString(bytes,android.util.Base64.NO_WRAP)),token).optJSONObject("data")
        data?.optString(kind+"_url") ?: throw VendorApiException("Store image upload failed.")
    }

    suspend fun saveStoreProfile(token: String, profile: VendorStoreProfile) = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("business_name", profile.businessName).put("business_type", profile.businessType).put("address", profile.address)
            .put("subtitle", profile.subtitle).put("opening_time", profile.openingTime ?: "").put("closing_time", profile.closingTime ?: "")
            .put("minimum_order", profile.minimumOrder).put("preparation_minutes", profile.preparationMinutes)
            .put("latitude", profile.latitude ?: JSONObject.NULL).put("longitude", profile.longitude ?: JSONObject.NULL)
        request("POST", "vendor/store/profile.php", body, token)
        Unit
    }

    suspend fun loadEarnings(token: String): VendorEarnings = withContext(Dispatchers.IO) {
        val json = request("GET", "vendor/earnings.php?fresh=${System.currentTimeMillis()}", token = token)
        val data = json.optJSONObject("data") ?: JSONObject()
        val s = data.optJSONObject("summary") ?: JSONObject()
        val arr = data.optJSONArray("recent")
        val recent = buildList {
            if (arr != null) for (i in 0 until arr.length()) {
                val r = arr.optJSONObject(i) ?: continue
                add(VendorEarningOrder(
                    id = r.optLong("id"), orderNo = r.optString("order_no"), amount = r.optDouble("amount"),
                    paymentMethod = r.optString("payment_method"), paymentStatus = r.optString("payment_status"),
                    completedAt = r.optString("completed_at")
                ))
            }
        }
        val payoutsJson = data.optJSONArray("payouts")
        val payouts = buildList {
            if (payoutsJson != null) for (i in 0 until payoutsJson.length()) {
                val r = payoutsJson.optJSONObject(i) ?: continue
                add(VendorPayout(
                    id = r.optLong("id"), amount = r.optDouble("amount"),
                    payoutMethod = r.optString("payout_method"), payoutAccount = r.optString("payout_account"),
                    status = r.optString("status", "pending"), adminNote = nullableString(r, "admin_note"),
                    requestedAt = r.optString("requested_at"), paidAt = nullableString(r, "paid_at")
                ))
            }
        }
        VendorEarnings(
            totalSales = s.optDouble("total_sales"), grossSales = s.optDouble("gross_sales"),
            platformCommission = s.optDouble("platform_commission"), todaySales = s.optDouble("today_sales"),
            weekSales = s.optDouble("week_sales"), monthSales = s.optDouble("month_sales"),
            deliveredOrders = s.optInt("delivered_orders"), payoutPaid = s.optDouble("payout_paid"),
            payoutReserved = s.optDouble("payout_reserved"), payoutAvailable = s.optDouble("payout_available"),
            minimumPayout = s.optDouble("minimum_payout", 500.0), payouts = payouts, recent = recent, note = data.optString("note")
        )
    }

    suspend fun submitPayout(token: String, amount: Double, method: String, account: String, note: String) = withContext(Dispatchers.IO) {
        val body = JSONObject().put("amount", amount).put("payout_method", method.trim()).put("payout_account", account.trim()).put("note", note.trim())
        request("POST", "vendor/finance/payout.php", body, token)
        Unit
    }


    suspend fun loadSocialFeed(token: String, following: Boolean = false, offset: Int = 0): List<VendorFeedPost> = withContext(Dispatchers.IO) {
        val mode = if (following) "following" else "for_you"
        val arr = request("GET", "social/feed.php?mode=$mode&limit=20&offset=$offset&fresh=${System.currentTimeMillis()}", token = token)
            .optJSONObject("data")?.optJSONArray("posts") ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val p = arr.optJSONObject(i) ?: continue
                add(VendorFeedPost(
                    id=p.optLong("id"), vendorId=p.optLong("vendor_id"), vendorName=p.optString("vendor_name","AYOO Store"), vendorEmoji=p.optString("vendor_emoji","🛍️"),
                    vendorProfilePhoto=nullableString(p,"vendor_profile_photo"),
                    productId=if(p.has("product_id")&&!p.isNull("product_id"))p.optLong("product_id")else null, productName=nullableString(p,"product_name"),
                    mediaType=p.optString("media_type","image"), mediaMime=p.optString("media_mime","image/jpeg"), caption=p.optString("caption"),
                    likes=p.optInt("likes"), comments=p.optInt("comments"), shares=p.optInt("shares"), views=p.optInt("views"), liked=p.optBoolean("liked"), following=p.optBoolean("following"), createdAt=p.optString("created_at")
                ))
            }
        }
    }

    suspend fun loadSocialMedia(token: String, postId: Long): VendorSocialMedia = withContext(Dispatchers.IO) {
        val connection = (URL(AppEnvironment.apiBaseUrl + "social/media.php?id=$postId&fresh=${System.currentTimeMillis()}").openConnection() as HttpURLConnection).apply {
            requestMethod="GET"; connectTimeout=10_000; readTimeout=30_000; doInput=true; useCaches=false
            setRequestProperty("Cache-Control","no-cache");setRequestProperty("Authorization","Bearer $token")
        }
        val status=connection.responseCode
        if(status !in 200..299){connection.disconnect();throw VendorApiException("Unable to load social media.")}
        val mime=connection.contentType?.substringBefore(';')?:"application/octet-stream";val bytes=connection.inputStream.use{it.readBytes()};connection.disconnect();VendorSocialMedia(bytes,mime)
    }

    suspend fun toggleSocialLike(token: String, postId: Long): VendorSocialLikeResult = withContext(Dispatchers.IO) {
        val d=request("POST","social/like.php",JSONObject().put("post_id",postId),token).optJSONObject("data")?:JSONObject()
        VendorSocialLikeResult(d.optBoolean("liked"),d.optInt("likes"))
    }
    suspend fun toggleSocialFollow(token: String, vendorId: Long): Boolean = withContext(Dispatchers.IO) {
        request("POST","social/follow.php",JSONObject().put("vendor_id",vendorId),token).optJSONObject("data")?.optBoolean("following")?:false
    }
    suspend fun loadSocialComments(postId: Long): List<VendorSocialComment> = withContext(Dispatchers.IO) {
        val arr=request("GET","social/comments.php?post_id=$postId&fresh=${System.currentTimeMillis()}").optJSONObject("data")?.optJSONArray("comments")?:return@withContext emptyList()
        buildList{for(i in 0 until arr.length()){val c=arr.optJSONObject(i)?:continue;add(VendorSocialComment(c.optLong("id"),c.optString("name"),c.optString("comment"),c.optString("created_at"),nullableString(c,"profile_photo")))}}
    }
    suspend fun addSocialComment(token: String, postId: Long, comment: String)=withContext(Dispatchers.IO){request("POST","social/comment.php",JSONObject().put("post_id",postId).put("comment",comment),token);Unit}
    suspend fun recordSocialShare(postId: Long)=withContext(Dispatchers.IO){request("POST","social/share.php",JSONObject().put("post_id",postId));Unit}
    suspend fun recordSocialView(postId: Long)=withContext(Dispatchers.IO){request("POST","social/view.php",JSONObject().put("post_id",postId));Unit}
    suspend fun reportSocialPost(token:String,postId:Long,reason:String)=withContext(Dispatchers.IO){request("POST","social/report.php",JSONObject().put("target_type","post").put("post_id",postId).put("reason",reason),token);Unit}

    suspend fun loadSocialPosts(token: String): List<VendorSocialPost> = withContext(Dispatchers.IO) {
        val arr = request("GET", "vendor/social/index.php", token = token).optJSONObject("data")?.optJSONArray("posts") ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val p = arr.optJSONObject(i) ?: continue
                add(VendorSocialPost(
                    id=p.optLong("id"), mediaType=p.optString("media_type","image"), mediaMime=p.optString("media_mime"), caption=p.optString("caption"),
                    productId=if(p.has("product_id")&&!p.isNull("product_id"))p.optLong("product_id")else null, productName=nullableString(p,"product_name"),
                    status=p.optString("status","published"), views=p.optInt("views"), likes=p.optInt("likes"), comments=p.optInt("comments"), shares=p.optInt("shares"), createdAt=p.optString("created_at")
                ))
            }
        }
    }

    suspend fun createSocialPost(token: String, bytes: ByteArray, mimeType: String, caption: String, productId: Long?): Long = withContext(Dispatchers.IO) {
        val boundary = "AYOO-SOCIAL-${System.currentTimeMillis()}"
        val connection = (URL(AppEnvironment.apiBaseUrl + "vendor/social/create.php").openConnection() as HttpURLConnection).apply {
            requestMethod="POST"; connectTimeout=20_000; readTimeout=60_000; setRequestProperty("Accept","application/json"); setRequestProperty("Content-Type","multipart/form-data; boundary=$boundary")
            setRequestProperty("Authorization","Bearer $token");doInput=true;doOutput=true
        }
        DataOutputStream(connection.outputStream).use { out ->
            fun text(v:String)=out.write(v.toByteArray(Charsets.UTF_8))
            text("--$boundary\r\nContent-Disposition: form-data; name=\"caption\"\r\n\r\n$caption\r\n")
            text("--$boundary\r\nContent-Disposition: form-data; name=\"product_id\"\r\n\r\n${productId ?: 0}\r\n")
            val ext = when { mimeType.contains("png")->"png"; mimeType.contains("webp")->"webp"; mimeType.contains("webm")->"webm"; mimeType.startsWith("video/")->"mp4"; else->"jpg" }
            text("--$boundary\r\nContent-Disposition: form-data; name=\"media\"; filename=\"post.$ext\"\r\nContent-Type: $mimeType\r\n\r\n");out.write(bytes);text("\r\n--$boundary--\r\n")
        }
        val json=readResponse(connection);json.optJSONObject("data")?.optLong("id") ?: 0L
    }

    suspend fun deleteSocialPost(token: String, postId: Long) = withContext(Dispatchers.IO) { request("POST","vendor/social/delete.php",JSONObject().put("post_id",postId),token); Unit }

    suspend fun loadPharmacyImage(token: String, requestId: Long): ByteArray = withContext(Dispatchers.IO) {
        val imageUrl = AppEnvironment.apiBaseUrl + "vendor/pharmacy/prescription.php?id=$requestId"
        val connection = (URL(imageUrl).openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            connectTimeout = 10_000
            readTimeout = 20_000
            setRequestProperty("Authorization", "Bearer $token")
            doInput = true
        }
        val status = connection.responseCode
        if (status !in 200..299) {
            val message = connection.errorStream?.bufferedReader()?.use { it.readText() }.orEmpty()
            connection.disconnect()
            throw VendorApiException(runCatching { JSONObject(message).optString("message") }.getOrNull().takeUnless { it.isNullOrBlank() } ?: "Unable to load prescription image.")
        }
        val bytes = connection.inputStream.use { it.readBytes() }
        connection.disconnect()
        bytes
    }

    suspend fun loadPharmacyRequests(token: String): List<VendorPharmacyRequest> = withContext(Dispatchers.IO) {
        val arr = request("GET", "vendor/pharmacy/index.php", token = token)
            .optJSONObject("data")?.optJSONArray("requests") ?: return@withContext emptyList()
        buildList {
            for (i in 0 until arr.length()) {
                val p = arr.optJSONObject(i) ?: continue
                add(parsePharmacyRequest(p))
            }
        }
    }

    suspend fun pharmacyAction(
        token: String,
        requestId: Long,
        action: String,
        message: String = "",
        subtotal: Double? = null,
        availabilityNotes: String = ""
    ) = withContext(Dispatchers.IO) {
        val body = JSONObject()
            .put("id", requestId)
            .put("action", action)
            .put("message", message)
        if (subtotal != null) body.put("subtotal", subtotal)
        if (availabilityNotes.isNotBlank()) body.put("availability_notes", availabilityNotes)
        request("POST", "vendor/pharmacy/action.php", body, token)
        Unit
    }

    private fun parsePharmacyRequest(p: JSONObject) = VendorPharmacyRequest(
        id = p.optLong("id"),
        requestNo = p.optString("request_no"),
        status = p.optString("status", "submitted"),
        statusLabel = p.optString("status_label", "Waiting for pharmacy"),
        paymentMethod = p.optString("payment_method", "cod"),
        paymentStatus = p.optString("payment_status", "unpaid"),
        requestedItems = p.optString("requested_items"),
        prescriptionImageUrl = p.optString("prescription_image_url"),
        customerNotes = nullableString(p, "customer_notes"),
        pharmacyMessage = nullableString(p, "pharmacy_message"),
        customerResponse = nullableString(p, "customer_response"),
        availabilityNotes = nullableString(p, "availability_notes"),
        quotedSubtotal = nullableDouble(p, "quoted_subtotal"),
        deliveryFee = p.optDouble("delivery_fee"),
        total = p.optDouble("total"),
        deliveryAddress = p.optString("delivery_address"),
        customerName = p.optString("customer_name", "Customer"),
        customerPhone = nullableString(p, "customer_phone"),
        riderName = nullableString(p, "rider_name"),
        createdAt = p.optString("created_at"),
        updatedAt = p.optString("updated_at")
    )

    private fun parseProduct(p: JSONObject) = VendorProduct(
        id = p.optLong("id"), name = p.optString("name"), description = p.optString("description"), category = p.optString("category"),
        price = p.optDouble("price"), promoPrice = nullableDouble(p, "promo_price"), effectivePrice = p.optDouble("effective_price", p.optDouble("price")),
        stockQuantity = if (p.isNull("stock_quantity")) null else p.optInt("stock_quantity"), imageUrl = nullableString(p, "image_url"),
        isAvailable = p.optBoolean("is_available", true),
        isLimitedDeal = p.optBoolean("is_limited_deal", false),
        isPopular = p.optBoolean("is_popular", false)
    )

    private fun nullableString(obj: JSONObject, key: String): String? {
        if (obj.isNull(key)) return null
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    private fun nullableDouble(obj: JSONObject, key: String): Double? {
        if (obj.isNull(key)) return null
        val d = obj.optDouble(key, Double.NaN)
        return d.takeIf { it.isFinite() }
    }

    private fun request(method: String, path: String, body: JSONObject? = null, token: String? = null): JSONObject {
        val connection = (URL(AppEnvironment.apiBaseUrl + path).openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 10_000
            readTimeout = 20_000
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
        return readResponse(connection)
    }

    private fun readResponse(connection: HttpURLConnection): JSONObject {
        val status = connection.responseCode
        val stream = if (status in 200..299) connection.inputStream else connection.errorStream
        val text = if (stream != null) BufferedReader(InputStreamReader(stream, Charsets.UTF_8)).use { it.readText() } else ""
        connection.disconnect()
        val json = try { JSONObject(text.ifBlank { "{}" }) } catch (_: Exception) { JSONObject() }
        if (status !in 200..299 || !json.optBoolean("success", status in 200..299)) {
            throw VendorApiException(json.optString("message", "Server error ($status)."))
        }
        return json
    }
}
