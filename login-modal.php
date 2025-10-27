<?php
// Only show if not logged in
if (!isset($_SESSION['user_id'])): 
?>
<div id="login-modal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-8 max-w-md w-full mx-4">
        <div class="security-indicator mb-4">
            <i class="fas fa-shield-alt"></i> Secure Login Required
        </div>
        
        <h2 class="text-2xl font-bold mb-6 text-center">Access Pinball Finder</h2>
        
        <form id="login-form" method="POST" action="api/login.php" class="secure-form">
            <input type="hidden" name="csrf_token" value="<?php echo Sanitizer::generateCSRFToken(); ?>">
            
            <div class="mb-4">
                <label for="login-email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address
                </label>
                <input type="email" id="login-email" name="email" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
            </div>
            
            <div class="mb-6">
                <label for="login-password" class="block text-sm font-medium text-gray-700 mb-2">
                    Password
                </label>
                <input type="password" id="login-password" name="password" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                <div id="password-strength" class="password-strength mt-2"></div>
            </div>
            
            <button type="submit" 
                    class="w-full bg-primary text-white py-2 px-4 rounded-md hover:bg-primary-dark transition duration-200 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-opacity-50">
                <i class="fas fa-lock mr-2"></i>Secure Login
            </button>
        </form>
        
        <div class="mt-4 text-center">
            <a href="register.php" class="text-primary hover:text-primary-dark text-sm">
                Don't have an account? Register
            </a>
        </div>
        
        <div class="mt-6 p-4 bg-gray-50 rounded-md">
            <h3 class="font-semibold text-sm mb-2">Security Features:</h3>
            <ul class="text-xs text-gray-600 space-y-1">
                <li><i class="fas fa-check text-green-500 mr-1"></i> End-to-end encryption</li>
                <li><i class="fas fa-check text-green-500 mr-1"></i> Rate limiting protection</li>
                <li><i class="fas fa-check text-green-500 mr-1"></i> Session timeout</li>
                <li><i class="fas fa-check text-green-500 mr-1"></i> CSRF protection</li>
            </ul>
        </div>
    </div>
</div>

<script>
document.getElementById('login-form').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    
    // Show loading state
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Authenticating...';
    submitBtn.disabled = true;
    
    fetch(this.action, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Login successful
            document.getElementById('login-modal').remove();
            location.reload();
        } else {
            // Login failed
            alert(data.message || 'Login failed. Please try again.');
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }
    })
    .catch(error => {
        console.error('Login error:', error);
        alert('An error occurred. Please try again.');
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});
</script>
<?php endif; ?>