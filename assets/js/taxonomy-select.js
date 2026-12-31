/**
 * StudyMate Premium Searchable Dependent Faculty & Department Dropdown Component
 */

const STUDYMATE_TAXONOMY = {
    "Faculty of Computing": [
        "Computer Science", "Software Engineering", "Computer Engineering", 
        "Information Systems", "Cyber Security", "Data Science", 
        "Artificial Intelligence", "Cloud Computing", "Business Information Systems", 
        "Information Technology"
    ],
    "Faculty of Information Technology": [
        "Information Technology", "Software Engineering", "Network Engineering", 
        "Cyber Security", "Cloud Computing", "Data Science", 
        "Artificial Intelligence", "Information Systems", "Business Information Systems", 
        "Multimedia Technology"
    ],
    "Faculty of Engineering": [
        "Civil Engineering", "Mechanical Engineering", "Electrical Engineering", 
        "Electronic Engineering", "Computer Engineering", "Chemical Engineering", 
        "Industrial Engineering", "Materials Engineering", "Textile Engineering", 
        "Marine Engineering", "Mechatronics Engineering", "Manufacturing Engineering", 
        "Automobile Engineering", "Environmental Engineering", "Geotechnical Engineering", 
        "Structural Engineering", "Transportation Engineering", "Power Engineering", 
        "Telecommunication Engineering", "Robotics Engineering"
    ],
    "Faculty of Science": [
        "Mathematics", "Statistics", "Physics", "Chemistry", "Biological Science", 
        "Botany", "Zoology", "Biochemistry", "Biotechnology", "Environmental Science", 
        "Industrial Mathematics", "Computational Science", "Microbiology", "Molecular Biology"
    ],
    "Faculty of Applied Sciences": [
        "Food Science", "Applied Mathematics", "Applied Physics", "Applied Chemistry", 
        "Applied Biology", "Sports Science", "Environmental Science", "Physical Science", 
        "Industrial Chemistry", "Biotechnology"
    ],
    "Faculty of Technology": [
        "Engineering Technology", "Information & Communication Technology", "Bio Systems Technology", 
        "Manufacturing Technology", "Materials Technology", "Food Technology", 
        "Agricultural Technology", "Energy Technology", "Nano Technology"
    ],
    "Faculty of Medicine": [
        "Medicine", "Medical Laboratory Science", "Medical Imaging", "Physiology", 
        "Anatomy", "Pharmacology", "Pathology", "Community Medicine", "Forensic Medicine", 
        "Clinical Medicine"
    ],
    "Faculty of Dental Sciences": [
        "Dental Surgery", "Oral Medicine", "Orthodontics", "Oral Pathology", 
        "Restorative Dentistry", "Community Dentistry"
    ],
    "Faculty of Allied Health Sciences": [
        "Medical Laboratory Sciences", "Radiography", "Radiotherapy", "Physiotherapy", 
        "Occupational Therapy", "Speech Therapy", "Pharmacy", "Nutrition", 
        "Health Information Management"
    ],
    "Faculty of Nursing": [
        "Nursing", "Community Nursing", "Mental Health Nursing", "Critical Care Nursing", 
        "Pediatric Nursing"
    ],
    "Faculty of Agriculture": [
        "Agricultural Technology", "Crop Science", "Animal Science", "Agribusiness Management", 
        "Agricultural Economics", "Plantation Management", "Soil Science", 
        "Agricultural Engineering", "Food Science"
    ],
    "Faculty of Agriculture & Plantation Management": [
        "Plantation Management", "Agribusiness", "Crop Science", "Plant Protection", 
        "Soil Science", "Agricultural Economics"
    ],
    "Faculty of Veterinary Medicine & Animal Science": [
        "Veterinary Medicine", "Animal Science", "Livestock Production", "Veterinary Public Health"
    ],
    "Faculty of Fisheries & Marine Sciences": [
        "Marine Biology", "Aquaculture", "Fisheries Science", "Oceanography", "Marine Technology"
    ],
    "Faculty of Management": [
        "Business Administration", "Human Resource Management", "Marketing Management", 
        "Accounting", "Finance", "Operations Management", "Project Management", 
        "Entrepreneurship", "Business Analytics", "Supply Chain Management", "International Business"
    ],
    "Faculty of Management Studies": [
        "Accounting", "Finance", "Marketing", "Business Economics", 
        "Human Resource Management", "Management Information Systems", 
        "Public Administration", "Operations Management"
    ],
    "Faculty of Business": [
        "Business Administration", "International Business", "Entrepreneurship", 
        "Business Analytics", "E-Commerce", "Logistics Management"
    ],
    "Faculty of Commerce": [
        "Commerce", "Accounting", "Finance", "Taxation", "Banking", "Insurance", "Economics"
    ],
    "Faculty of Arts": [
        "English", "Sinhala", "Tamil", "History", "Geography", "Political Science", 
        "Economics", "International Relations", "Sociology", "Psychology", "Philosophy", 
        "Archaeology", "Pali & Buddhist Studies", "Western Classical Culture", 
        "Mass Communication", "Media Studies", "Fine Arts"
    ],
    "Faculty of Humanities": [
        "English", "Sinhala", "Tamil", "Linguistics", "Translation Studies", 
        "Religious Studies", "History", "Philosophy"
    ],
    "Faculty of Social Sciences": [
        "Economics", "Geography", "Political Science", "International Relations", 
        "Psychology", "Sociology", "Demography", "Anthropology", "Social Statistics"
    ],
    "Faculty of Education": [
        "Educational Psychology", "Teacher Education", "Curriculum Studies", 
        "Educational Leadership", "Early Childhood Education", "Special Needs Education", 
        "Science Education", "English Education", "Mathematics Education"
    ],
    "Faculty of Law": [
        "Law", "International Law", "Commercial Law", "Criminal Law", "Public Law", "Private Law"
    ],
    "Faculty of Architecture": [
        "Architecture", "Landscape Architecture", "Interior Design", "Urban Design"
    ],
    "Faculty of Built Environment": [
        "Quantity Surveying", "Facilities Management", "Construction Management", "Building Economics"
    ],
    "Faculty of Surveying": [
        "Geomatics", "Land Surveying", "Geoinformatics", "Remote Sensing", "GIS"
    ],
    "Faculty of Indigenous Medicine": [
        "Ayurveda", "Siddha Medicine", "Unani Medicine", "Traditional Medicine"
    ],
    "Faculty of Music": [
        "Western Music", "Eastern Music", "Music Technology"
    ],
    "Faculty of Performing Arts": [
        "Dance", "Drama", "Theatre", "Music Performance"
    ],
    "Faculty of Visual Arts": [
        "Painting", "Sculpture", "Graphic Design", "Visual Communication", 
        "Photography", "Multimedia Arts", "Animation"
    ],
    "Faculty of Graduate Studies": [
        "Advanced Studies", "Multidisciplinary Research", "Higher Degrees", "Professional Studies"
    ]
};

/**
 * Enhanced Searchable Custom Dropdown Component
 */
function makeSelectSearchable(selectEl, placeholderText = 'Search option...') {
    if (!selectEl || selectEl.dataset.customSearchInit === 'true') return;
    selectEl.dataset.customSearchInit = 'true';

    // Hide native select visually while keeping it form-submittable
    selectEl.style.display = 'none';

    // Outer wrapper
    const wrapper = document.createElement('div');
    wrapper.className = 'custom-select-container';
    wrapper.style.position = 'relative';
    wrapper.style.width = '100%';
    wrapper.style.maxWidth = '100%';
    wrapper.style.boxSizing = 'border-box';

    selectEl.parentNode.insertBefore(wrapper, selectEl);
    wrapper.appendChild(selectEl);

    // Trigger button
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'form-control custom-select-trigger';
    trigger.style.display = 'flex';
    trigger.style.alignItems = 'center';
    trigger.style.justifyContent = 'space-between';
    trigger.style.cursor = 'pointer';
    trigger.style.textAlign = 'left';
    trigger.style.userSelect = 'none';
    trigger.style.width = '100%';
    trigger.style.boxSizing = 'border-box';

    const triggerText = document.createElement('span');
    triggerText.className = 'custom-select-trigger-text';
    triggerText.textContent = selectEl.options[selectEl.selectedIndex]?.text || '-- Select --';
    triggerText.style.overflow = 'hidden';
    triggerText.style.textOverflow = 'ellipsis';
    triggerText.style.whiteSpace = 'nowrap';

    const arrow = document.createElement('span');
    arrow.innerHTML = '&#9662;'; // Down arrow
    arrow.style.fontSize = '0.75rem';
    arrow.style.color = 'var(--text-muted)';
    arrow.style.marginLeft = '0.5rem';

    trigger.appendChild(triggerText);
    trigger.appendChild(arrow);
    wrapper.appendChild(trigger);

    // Menu Popup
    const menu = document.createElement('div');
    menu.className = 'custom-select-menu';
    menu.style.display = 'none';
    menu.style.position = 'absolute';
    menu.style.top = 'calc(100% + 4px)';
    menu.style.left = '0';
    menu.style.right = '0';
    menu.style.zIndex = '99999';
    menu.style.background = 'var(--bg-card, #1e1b4b)';
    menu.style.border = '1px solid var(--border-color, rgba(255,255,255,0.15))';
    menu.style.borderRadius = 'var(--radius-md, 8px)';
    menu.style.boxShadow = '0 12px 30px rgba(0,0,0,0.6)';
    menu.style.padding = '0.5rem';

    // Search Input inside menu
    const searchBox = document.createElement('input');
    searchBox.type = 'text';
    searchBox.className = 'form-control custom-select-search';
    searchBox.placeholder = placeholderText;
    searchBox.style.marginBottom = '0.5rem';
    searchBox.style.fontSize = '0.85rem';
    searchBox.style.padding = '0.4rem 0.75rem';

    menu.appendChild(searchBox);

    // Options Container
    const optionsContainer = document.createElement('div');
    optionsContainer.className = 'custom-select-options';
    optionsContainer.style.maxHeight = '200px';
    optionsContainer.style.overflowY = 'auto';

    menu.appendChild(optionsContainer);
    wrapper.appendChild(menu);

    function renderOptions() {
        optionsContainer.innerHTML = '';
        const filterVal = searchBox.value.toLowerCase().trim();

        for (let i = 0; i < selectEl.options.length; i++) {
            const opt = selectEl.options[i];
            const text = opt.text;
            const val = opt.value;

            if (filterVal && val && !text.toLowerCase().includes(filterVal)) {
                continue;
            }

            const item = document.createElement('div');
            item.className = 'custom-select-option';
            item.textContent = text;
            item.style.padding = '0.5rem 0.75rem';
            item.style.borderRadius = 'var(--radius-sm, 6px)';
            item.style.cursor = 'pointer';
            item.style.fontSize = '0.9rem';
            item.style.color = val ? 'var(--text-main, #fff)' : 'var(--text-muted, #94a3b8)';
            item.style.transition = 'all 0.15s ease';

            if (selectEl.value === val) {
                item.style.background = 'var(--primary-color, #6366f1)';
                item.style.color = '#ffffff';
                item.style.fontWeight = '600';
            }

            item.addEventListener('mouseenter', () => {
                if (selectEl.value !== val) {
                    item.style.background = 'rgba(99, 102, 241, 0.15)';
                    item.style.color = 'var(--primary-color, #6366f1)';
                }
            });

            item.addEventListener('mouseleave', () => {
                if (selectEl.value !== val) {
                    item.style.background = 'transparent';
                    item.style.color = val ? 'var(--text-main, #fff)' : 'var(--text-muted, #94a3b8)';
                }
            });

            item.addEventListener('click', (e) => {
                e.stopPropagation();
                selectEl.value = val;
                triggerText.textContent = text;
                menu.style.display = 'none';
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            });

            optionsContainer.appendChild(item);
        }

        if (optionsContainer.children.length === 0) {
            const noRes = document.createElement('div');
            noRes.textContent = 'No matching options';
            noRes.style.padding = '0.5rem 0.75rem';
            noRes.style.color = 'var(--text-muted)';
            noRes.style.fontSize = '0.85rem';
            noRes.style.fontStyle = 'italic';
            optionsContainer.appendChild(noRes);
        }
    }

    // Toggle menu
    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        if (selectEl.disabled) return;

        const isVisible = menu.style.display === 'block';
        // Close any other open custom selects
        document.querySelectorAll('.custom-select-menu').forEach(m => m.style.display = 'none');

        if (!isVisible) {
            menu.style.display = 'block';
            searchBox.value = '';
            renderOptions();
            setTimeout(() => searchBox.focus(), 50);
        }
    });

    searchBox.addEventListener('input', renderOptions);
    searchBox.addEventListener('click', e => e.stopPropagation());

    // Sync trigger text when select value changes externally
    selectEl.addEventListener('change', () => {
        triggerText.textContent = selectEl.options[selectEl.selectedIndex]?.text || '-- Select --';
        if (selectEl.disabled) {
            trigger.style.opacity = '0.6';
            trigger.style.cursor = 'not-allowed';
        } else {
            trigger.style.opacity = '1';
            trigger.style.cursor = 'pointer';
        }
    });

    // Close on outside click
    document.addEventListener('click', () => {
        menu.style.display = 'none';
    });

    // Sync initial disabled state
    if (selectEl.disabled) {
        trigger.style.opacity = '0.6';
        trigger.style.cursor = 'not-allowed';
    }
}

/**
 * Main Initialization Helper for Dependent Faculty -> Department Selects
 */
function initFacultyDepartmentSelect(facultySelectId, departmentSelectId, initialFaculty = '', initialDepartment = '') {
    const facultySelect = typeof facultySelectId === 'string' ? document.getElementById(facultySelectId) : facultySelectId;
    const departmentSelect = typeof departmentSelectId === 'string' ? document.getElementById(departmentSelectId) : departmentSelectId;

    if (!facultySelect || !departmentSelect) return;

    // 1. Populate Faculty Dropdown
    facultySelect.innerHTML = '<option value="">-- Select Faculty --</option>';
    Object.keys(STUDYMATE_TAXONOMY).forEach(fac => {
        const opt = document.createElement('option');
        opt.value = fac;
        opt.textContent = fac;
        if (fac === initialFaculty) {
            opt.selected = true;
        }
        facultySelect.appendChild(opt);
    });

    // Function to populate department dropdown based on selected faculty
    function populateDepartments(selectedFaculty, targetDepartment = '') {
        departmentSelect.innerHTML = '';
        
        if (!selectedFaculty || !STUDYMATE_TAXONOMY[selectedFaculty]) {
            departmentSelect.disabled = true;
            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = '-- Select Faculty First --';
            departmentSelect.appendChild(defaultOpt);
            departmentSelect.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }

        departmentSelect.disabled = false;
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Select Department --';
        departmentSelect.appendChild(defaultOpt);

        const depts = STUDYMATE_TAXONOMY[selectedFaculty];
        depts.forEach(dept => {
            const opt = document.createElement('option');
            opt.value = dept;
            opt.textContent = dept;
            if (dept === targetDepartment) {
                opt.selected = true;
            }
            departmentSelect.appendChild(opt);
        });

        departmentSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // 2. Handle Faculty Selection Change
    facultySelect.addEventListener('change', function () {
        populateDepartments(this.value, '');
    });

    // 3. Initial state setup
    const selectedFac = initialFaculty || facultySelect.value;
    populateDepartments(selectedFac, initialDepartment);

    // 4. Attach custom searchable dropdown UI
    makeSelectSearchable(facultySelect, '🔍 Search Faculty...');
    makeSelectSearchable(departmentSelect, '🔍 Search Department...');
}
