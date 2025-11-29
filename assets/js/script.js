document.addEventListener('DOMContentLoaded', function() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    const autoDismissAlerts = document.querySelectorAll('.alert.auto-dismiss');
    autoDismissAlerts.forEach(function(alert) {
        setTimeout(function() {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });
    
    const messageContent = document.getElementById('content');
    if (messageContent) {
        const charCount = document.createElement('div');
        charCount.className = 'form-text text-end';
        charCount.textContent = 'Character count: 0';
        messageContent.parentNode.appendChild(charCount);
        
        messageContent.addEventListener('input', function() {
            charCount.textContent = 'Character count: ' + this.value.length;
        });
    }
});