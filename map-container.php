<div class="map-container">
    <div id="map"></div>
    
    <!-- Improved Search Box -->
    <div class="map-search-container">
        <div class="map-search-box" id="map-search-box">
            <div class="map-search-input-container">
                <i class="fas fa-search map-search-icon"></i>
                <input type="text" class="map-search-input" id="map-search-input" placeholder="Search for pinball locations or any address...">
                <button class="map-search-action" id="clear-search">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="map-search-actions">
                <button class="map-search-action active" id="search-all">
                    <i class="fas fa-map-marker-alt"></i> All Locations
                </button>
                <button class="map-search-action" id="search-favorites">
                    <i class="fas fa-star"></i> Favorites
                </button>
                <button class="map-search-action" id="search-open">
                    <i class="fas fa-clock"></i> Open Now
                </button>
            </div>
        </div>
        <div class="search-suggestions" id="search-suggestions">
            <!-- Search suggestions will appear here -->
        </div>
    </div>
    
    <!-- Search Results Panel -->
    <div class="search-results" id="search-results-panel">
        <div class="search-results-header">
            <div class="search-results-title">Search Results</div>
            <button class="search-results-close" id="search-results-close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="search-results-items" id="search-results-items">
            <!-- Search results will appear here -->
        </div>
    </div>
    
    <!-- Enhanced Map Controls -->
    <div class="map-controls">
        <div class="map-control-group">
            <button class="map-control-btn" id="zoom-in">
                <i class="fas fa-plus"></i>
            </button>
            <button class="map-control-btn" id="zoom-out">
                <i class="fas fa-minus"></i>
            </button>
        </div>
        <button class="map-control-btn" id="reset-view">
            <i class="fas fa-crosshairs"></i>
        </button>
        <button class="map-control-btn" id="toggle-location-list">
            <i class="fas fa-list"></i>
        </button>
    </div>
    
    <!-- Map Type Selector -->
    <div class="map-type-selector">
        <button class="map-type-btn active" id="map-type-street" data-type="street">
            <i class="fas fa-road"></i>
            <div class="map-type-tooltip">Default Map</div>
        </button>
        <button class="map-type-btn" id="map-type-satellite" data-type="satellite">
            <i class="fas fa-globe-americas"></i>
            <div class="map-type-tooltip">Satellite View</div>
        </button>
        <button class="map-type-btn" id="map-type-terrain" data-type="terrain">
            <i class="fas fa-mountain"></i>
            <div class="map-type-tooltip">Terrain View</div>
        </button>
        <button class="map-type-btn" id="map-type-dark" data-type="dark">
            <i class="fas fa-moon"></i>
            <div class="map-type-tooltip">Dark Mode</div>
        </button>
    </div>
    
    <!-- Quick Search Buttons -->
    <div class="quick-search">
        <button class="quick-search-btn" id="search-newyork">
            <i class="fas fa-city"></i> New York
        </button>
        <button class="quick-search-btn" id="search-london">
            <i class="fas fa-landmark"></i> London
        </button>
        <button class="quick-search-btn" id="search-tokyo">
            <i class="fas fa-torii-gate"></i> Tokyo
        </button>
    </div>
    
    <!-- Location List -->
    <div class="location-list" id="location-list">
        <div class="location-list-header">
            <div class="location-list-title">Nearby Locations</div>
            <button class="location-list-close" id="location-list-close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="location-list-items" id="location-list-items">
            <!-- Location items will be dynamically inserted here -->
        </div>
    </div>
</div>