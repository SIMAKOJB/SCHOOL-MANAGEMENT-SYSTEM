function openAddModal() {
    document.getElementById('addUserModal').style.display = 'flex';
    document.getElementById('addUserForm').reset();
    document.body.style.overflow = 'hidden';
}

function openEditModal(user) {
    document.getElementById('editUserModal').style.display = 'flex';
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_full_name').value = user.full_name;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_email').value = user.email;
    document.getElementById('edit_phone').value = user.phone || '';
    document.getElementById('edit_role').value = user.role;
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
    document.body.style.overflow = 'auto';
}

function printTable() {
    const table = document.getElementById('usersTable');
    const printWindow = window.open('', '_blank');
    
    let tableHTML = `
        <table border="1" style="width:100%; border-collapse:collapse;">
        <thead>
            <tr>
                <th>Full Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Role</th>
                <th>Created Date</th>
            </tr>
        </thead>
        <tbody>
    `;
    
    document.querySelectorAll('#usersTable .data-row').forEach(row => {
        const cells = row.querySelectorAll('td');
        const fullName = cells[0].querySelector('.user-info strong').textContent;
        const username = cells[1].querySelector('.username').textContent;
        const email = cells[2].querySelector('.email').textContent.trim();
        const phone = cells[2].querySelector('.phone') ? cells[2].querySelector('.phone').textContent.trim() : 'N/A';
        const role = cells[3].querySelector('.role-badge').textContent.trim();
        const created = cells[4].querySelector('strong').textContent;
        
        tableHTML += `
            <tr>
                <td>${fullName}</td>
                <td>${username}</td>
                <td>${email}</td>
                <td>${phone}</td>
                <td>${role}</td>
                <td>${created}</td>
            </tr>
        `;
    });
    
    tableHTML += '</tbody></table>';
    
    printWindow.document.write(`
        <html>
            <head>
                <title>User Management Report</title>
                <style>
                    body { 
                        font-family: Arial, sans-serif; 
                        margin: 20px; 
                        color: #333;
                    }
                    h1 { 
                        color: #2c3e50; 
                        border-bottom: 2px solid #3498db;
                        padding-bottom: 10px;
                    }
                    table { 
                        width: 100%; 
                        border-collapse: collapse; 
                        margin: 20px 0; 
                        font-size: 14px;
                    }
                    th, td { 
                        border: 1px solid #ddd; 
                        padding: 12px; 
                        text-align: left; 
                    }
                    th { 
                        background-color: #2c3e50; 
                        color: white; 
                        font-weight: bold; 
                    }
                    tr:nth-child(even) { 
                        background-color: #f8f9fa; 
                    }
                </style>
            </head>
            <body>
                <h1>User Management Report</h1>
                <p><strong>Generated on:</strong> ${new Date().toLocaleString()}</p>
                <p><strong>Total Users:</strong> ${document.querySelectorAll('#usersTable .data-row').length}</p>
                ${tableHTML}
            </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
}

function exportToCSV() {
    const rows = [];
    const headers = ['Full Name', 'Username', 'Email', 'Phone', 'Role', 'Created Date'];
    rows.push(headers.join(','));
    
    document.querySelectorAll('#usersTable .data-row').forEach(row => {
        const cells = row.querySelectorAll('td');
        const fullName = cells[0].querySelector('.user-info strong').textContent;
        const username = cells[1].querySelector('.username').textContent;
        const email = cells[2].querySelector('.email').textContent.trim();
        const phone = cells[2].querySelector('.phone') ? cells[2].querySelector('.phone').textContent.trim() : '';
        const role = cells[3].querySelector('.role-badge').textContent.trim();
        const created = cells[4].querySelector('strong').textContent;
        
        const rowData = [
            `"${fullName.replace(/"/g, '""')}"`,
            `"${username.replace(/"/g, '""')}"`,
            `"${email.replace(/"/g, '""')}"`,
            `"${phone.replace(/"/g, '""')}"`,
            `"${role.replace(/"/g, '""')}"`,
            `"${created.replace(/"/g, '""')}"`
        ];
        
        rows.push(rowData.join(','));
    });
    
    const csvContent = rows.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `users_export_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.alert-close').forEach(button => {
        button.addEventListener('click', function() {
            this.closest('.alert-success, .alert-error').style.display = 'none';
        });
    });
    
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                closeModal(modal.id);
            }
        });
    });
    
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            modals.forEach(modal => {
                closeModal(modal.id);
            });
        }
    });
    
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let valid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    valid = false;
                    field.style.borderColor = '#e74c3c';
                } else {
                    field.style.borderColor = '';
                }
            });
            
            const passwordField = this.querySelector('input[type="password"][name="password"]');
            if (passwordField && passwordField.value && passwordField.value.length < 8) {
                valid = false;
                passwordField.style.borderColor = '#e74c3c';
                alert('Password must be at least 8 characters long.');
            }
            
            if (!valid) {
                e.preventDefault();
            }
        });
    });
});