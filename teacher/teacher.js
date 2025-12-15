document.addEventListener('DOMContentLoaded', () => {
    // ------------------------------------
    // 1. MODAL FUNCTIONS (From old HTML)
    // ------------------------------------
    window.openModal = function(modalId) {
        document.getElementById(modalId).style.display = "block";
    }

    window.closeModal = function(modalId) {
        document.getElementById(modalId).style.display = "none";
    }

    // Close the modal if the user clicks anywhere outside of the modal content
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = "none";
        }
    }

    // ------------------------------------
    // 2. CORE DATA LOADING FUNCTIONS
    // ------------------------------------
    
    // Base function for fetching data
    async function fetchData(endpoint, classId = null) {
        const url = classId ? `${endpoint}?class_id=${classId}` : endpoint;
        try {
            const response = await fetch(url);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.error(`Error fetching data from ${endpoint}:`, error);
            return null;
        }
    }

    // RENDER CLASS SELECTOR
    async function loadClasses() {
        const classes = await fetchData('api/get_classes.php');
        const select = document.getElementById('class-select');
        select.innerHTML = ''; 
        
        if (classes && classes.length) {
            classes.forEach(cls => {
                const option = document.createElement('option');
                option.value = cls.id; // Assuming class object has 'id' and 'name'
                option.textContent = cls.name; 
                select.appendChild(option);
            });
            // Load the dashboard data for the initially selected class
            loadDashboardData(select.value);
            
            // Add change listener
            select.addEventListener('change', (e) => loadDashboardData(e.target.value));
        } else {
            select.innerHTML = '<option>No Classes Available</option>';
        }
    }
    
    // RENDER MAIN DASHBOARD CONTENT
    async function loadDashboardData(classId) {
        // Load Quizzes and Materials (combined list)
        const managementList = document.getElementById('management-list');
        managementList.innerHTML = 'Loading materials and quizzes...';
        
        const materials = await fetchData('api/get_materials.php', classId);
        const quizzes = await fetchData('api/get_teacher_quizzes.php', classId); // Use get_teacher_quizzes.php
        
        if (materials && quizzes) {
            const items = [...materials, ...quizzes].sort((a, b) => new Date(a.date) - new Date(b.date));
            managementList.innerHTML = ''; // Clear loading text
            items.forEach(item => {
                const isQuiz = item.type === 'quiz'; // Assuming your PHP returns a 'type' field
                const title = item.title || item.name; // Use appropriate field
                const icon = isQuiz ? '📝' : '📘';
                
                managementList.innerHTML += `
                    <div class="list-item">
                        <span class="item-title">${icon} ${title} (${isQuiz ? 'Quiz' : 'Material'})</span>
                        <div class="item-actions">
                            <a href="edit_${isQuiz ? 'quiz' : 'material'}.php?id=${item.id}" class="edit-btn">Edit</a>
                            <button class="remove-btn" onclick="removeItem(${item.id}, '${isQuiz ? 'quiz' : 'material'}')">Remove</button>
                        </div>
                    </div>
                `;
            });
        }
        
        // Load Progress
        const progressData = await fetchData('api/get_progress.php', classId);
        const progressTableBody = document.getElementById('progress-table-body');
        progressTableBody.innerHTML = '';
        if (progressData && progressData.length) {
            progressData.forEach(student => {
                progressTableBody.innerHTML += `
                    <tr>
                        <td>${student.name}</td>
                        <td>${student.avg_score}</td>
                        <td>${student.latest_date}</td>
                    </tr>
                `;
            });
        }

        // Load Overview (Assuming a PHP endpoint returns aggregated stats)
        // NOTE: This assumes 'get_classes.php' or a new one returns class summary. 
        // We'll simulate with hardcoded data for now.
        const summaryPanel = document.getElementById('class-summary');
        summaryPanel.innerHTML = `
            <p><strong>Class summary</strong></p>
            <p>Total Quizzes: <span>${quizzes ? quizzes.length : 'N/A'}</span></p>
            <p>Average XP/Student: <span>83</span></p>
            <p>Average Class Score: <span class="score-value">75%</span></p>
        `;
    }

    // ------------------------------------
    // 3. ACTION HANDLERS
    // ------------------------------------
    
    // Remove Item Function
    window.removeItem = async function(itemId, itemType) {
        if (!confirm(`Are you sure you want to remove this ${itemType}?`)) {
            return;
        }

        const endpoint = itemType === 'quiz' ? 'api/remove_quiz.php' : 'api/remove_material.php';
        
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: itemId })
            });

            if (response.ok) {
                alert(`${itemType} removed successfully!`);
                // Reload data for the current class
                const currentClassId = document.getElementById('class-select').value;
                loadDashboardData(currentClassId);
            } else {
                alert(`Failed to remove ${itemType}.`);
            }
        } catch (error) {
            console.error(`Error removing ${itemType}:`, error);
        }
    }
    
    // Initial call to start the dashboard loading process
    loadClasses();
});

// ------------------------------------
// 4. MODAL SUBMISSION LOGIC (AJAX Forms)
// ------------------------------------

// Handle Add Material Form Submission
document.getElementById('addMaterialForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('class_id', document.getElementById('class-select').value);

    try {
        const response = await fetch('api/add_materials.php', {
            method: 'POST',
            body: formData
        });

        if (response.ok) {
            alert('Material added successfully!');
            closeModal('addMaterialModal');
            loadDashboardData(document.getElementById('class-select').value); // Reload
        } else {
            alert('Failed to add material.');
        }
    } catch (error) {
        console.error('Error adding material:', error);
    }
});

// Handle Add Quiz Form Submission (Placeholder - needs advanced logic for different quiz types)
// For now, let's ensure the quiz modal form has an ID:
document.getElementById('addQuizForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('class_id', document.getElementById('class-select').value);
    
    // NOTE: You must include logic here to collect the selected exercise type 
    // and the specific question/answer data structure required by 'create_quiz.php'.

    try {
        const response = await fetch('api/create_quiz.php', {
            method: 'POST',
            body: formData
        });

        if (response.ok) {
            alert('Quiz added successfully!');
            closeModal('addQuizModal');
            loadDashboardData(document.getElementById('class-select').value); // Reload
        } else {
            alert('Failed to add quiz.');
        }
    } catch (error) {
        console.error('Error adding quiz:', error);
    }
});